<?php

declare(strict_types=1);

namespace Nebula\Core\ViewModel;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Backend\Model\Menu;
use Magento\Backend\Model\Menu\Config as MenuConfig;
use Magento\Backend\Model\Menu\Filter\IteratorFactory;
use Magento\Backend\Model\Menu\Item;
use Magento\Backend\Model\UrlInterface;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\AbstractComposite;
use Magento\Framework\App\Route\ConfigInterface as RouteConfig;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Nebula\Component\Model\Selection\SelectionSourceRegistry;
use Nebula\Core\Api\V1\PaletteItemFilterInterface;

/**
 * Every admin page the current user can open, flattened for the Cmd-K palette.
 *
 * Built from the SAME menu the sidebar renders, through the SAME
 * `Menu\Filter\IteratorFactory` — the iterator that skips items the role is not
 * allowed and items that are disabled. That is the whole reason this class is
 * thin: the palette must never offer a destination that answers "you need more
 * permissions", and the way to guarantee that is to never learn about it. A
 * palette with its own idea of the menu is a second ACL implementation, and the
 * second one is always the one that drifts.
 *
 * It also means the ten role templates decide what each admin's palette
 * contains, for free: an Analyst opens it and sees the dashboard and reports,
 * because that is what their menu is.
 *
 * Only leaves are listed. A branch like "Catalog" has no URL of its own; its
 * title becomes the breadcrumb that tells two identically-named leaves apart —
 * "Sales › Operations › Orders" against "Reports › Orders".
 *
 * CONFIGURATION IS INDEXED TOO, and it is most of what the palette is for.
 *
 * Until 2026-08-22 this listed the menu and nothing else, which meant roughly 1,500 settings
 * across 58 config sections were unreachable by search: "Stores › Configuration" is ONE menu item,
 * and everything inside it is a `system.xml` tree the menu knows nothing about. Someone looking
 * for gift messages typed "gift", got no results, and reasonably concluded the feature did not
 * exist. It did; it was four clicks and a scroll away.
 *
 * Sections and groups are listed, fields are not. A field-level index would be ~1,500 more entries
 * on every admin page and would bury the menu results under near-duplicate labels ("Enabled",
 * "Enabled", "Enabled"). Group level is where the labels are still distinct enough to search.
 *
 * The ACL rule is the same one the menu half obeys: `Section::isVisible()` already folds in
 * `isAllowed()` against the section's `resource`, so a role that cannot open a section never
 * learns it exists. Same reasoning as above — the palette must not be a second ACL implementation.
 *
 * WHAT IT COSTS, measured on this install 2026-08-22: 470 entries, 380 of them config, serialised
 * into an attribute on every admin page. 92 KB raw, 7.7 KB gzipped — the URLs are half the raw
 * bytes and almost none of the compressed ones, because they share a prefix. That was cheap enough
 * to leave alone rather than build a lazy-loading endpoint or a compact encoding for. If the
 * estate grows and this stops being true, the first move is dropping `url` and rebuilding it
 * client-side from the section id, which is where 48 of those 92 KB are.
 *
 * RECORDS ARE NOT IN THAT ATTRIBUTE, and cannot be.
 *
 * A customer, an order or any other row of the merchant's own data is the thing an admin
 * actually types into a launcher, and it is exactly the thing that cannot be serialised into
 * every page: you can flatten 470 destinations, not a customer table. So records are fetched,
 * and the endpoint they are fetched from is the one that already exists —
 * `nebula/selection/search?source=<alias>`, which dispatches through
 * `SelectionSourceRegistry` and is capped server-side.
 *
 * Reusing it is what keeps the founding rule above intact rather than merely convenient. The
 * endpoint's `_isAllowed()` is `isAllowed($registry->get($alias)->getAclResource())`, so a source
 * declares its permission once, in the source class, and both halves read that one declaration:
 * the endpoint refuses a source the role may not use, and {@see self::getRecordSources()} keeps
 * that source out of the page so the palette never queries it in the first place. Those are the
 * same check against the same declared resource, not two implementations of one rule — the second
 * implementation is the one that drifts, and there isn't one.
 *
 * `$recordSources` maps a registered source alias to the group label its rows are filed under.
 * Contributing modules fill it from their own `di.xml`, next to the `SelectionSourceRegistry`
 * entry that makes the alias searchable, so adding an entity to the palette is one source class
 * and two lines of DI. The palette itself knows about no entity in particular; with an empty map
 * it behaves exactly as it did before records existed.
 *
 * PINS AND RECENTS live in the browser, keyed per admin user ({@see self::getStorageKey()}), and
 * are checked against this page's lists every time the palette opens. A stored page counts only
 * while it is still among {@see self::getItems()}; a stored record only while its source is still
 * in {@see self::getRecordSources()} and `nebula/selection/resolve` still returns it. Only keys
 * are stored (a page's menu key, a record's source and ref), so the label and URL shown are always
 * the live ones and no record data such as a customer's name or email is left in the browser.
 *
 * THE JUMP answers a pasted admin URL, an exact increment id or an exact SKU with the one record it
 * names, over `nebula/selection/jump` ({@see \Nebula\Component\Model\Selection\JumpResolver}).
 * Each hit is checked server side against its source's declared resource, and its URL is built for
 * this session, so a URL pasted from another session opens with a valid key. The idea comes from
 * BigBridge QuickNav (MIT); no QuickNav code was copied.
 *
 * LIMITER KEYWORDS: `$recordPrefixes` maps a source alias to a short prefix, so `o: 1000123` searches
 * orders alone. The prefix rides on the source entry {@see self::getRecordSources()} returns, so the
 * hint lists only the prefixes of sources this role may search. The idea comes from BigBridge
 * QuickNav (MIT); no QuickNav code was copied.
 */
class CommandPalette implements ArgumentInterface
{
    /**
     * Characters before a keystroke reaches the database.
     *
     * Cmd-K plus one character would otherwise put a `LIKE '%a%'` across every registered source
     * on every admin's first keypress. Three is where a query starts to mean something: a partial
     * email, a name, the tail of an increment id.
     */
    private const MIN_QUERY_LENGTH = 3;

    /**
     * Rows fetched per source, per query.
     *
     * A fixed quota per source rather than a ranked mix: ranking a customer against an order
     * means inventing a comparable score for two things that share no field, and the cheap answer
     * is the honest one. Five is enough to recognise the row you meant and short enough that the
     * static menu results above it stay on screen.
     */
    private const RESULTS_PER_SOURCE = 5;

    /** @var array<int, array{label: string, path: string, url: string}>|null */
    private ?array $items = null;

    /**
     * @param array<string, string> $recordSources selection-source alias => group label
     * @param array<string, string> $recordPrefixes selection-source alias => limiter keyword
     * @param array<string, PaletteItemFilterInterface> $itemFilters run in key order after the ACL pass
     */
    public function __construct(
        private readonly MenuConfig $menuConfig,
        private readonly IteratorFactory $iteratorFactory,
        private readonly Structure $configStructure,
        private readonly UrlInterface $urlBuilder,
        private readonly SelectionSourceRegistry $selectionSources,
        private readonly AuthorizationInterface $authorization,
        private readonly AuthSession $authSession,
        private readonly RouteConfig $routeConfig,
        private readonly array $recordSources = [],
        private readonly array $recordPrefixes = [],
        private readonly array $itemFilters = []
    ) {
    }

    /**
     * @return array<int, array{label: string, path: string, url: string}>
     */
    public function getItems(): array
    {
        if ($this->items === null) {
            $this->items = [];
            $this->collect($this->menuConfig->getMenu(), [], $this->items);
            $this->collectConfig($this->items);
            $this->items = $this->applyItemFilters($this->items);
        }

        return $this->items;
    }

    /**
     * The record sources this role may search, in declaration order.
     *
     * Filtered by the resource the source itself declares, read from the registry — the same
     * value, from the same object, that the search endpoint checks before it answers. An alias
     * with no registered source is dropped rather than shipped as a query that can only 404: a
     * module can contribute a palette entry and have its source registration disabled underneath
     * it, and a launcher that offers a group which never returns anything is worse than one that
     * does not offer it.
     *
     * A prefix is kept only when it is lowercase letters and not already taken by an earlier
     * source, so typing one can never mean two sources; a source without one is searched as usual.
     *
     * @return array<int, array{alias: string, label: string, prefix: string}>
     */
    public function getRecordSources(): array
    {
        $sources = [];
        $taken = [];

        foreach ($this->recordSources as $alias => $label) {
            $alias = (string) $alias;

            if (!$this->selectionSources->has($alias)) {
                continue;
            }

            if (!$this->authorization->isAllowed($this->selectionSources->get($alias)->getAclResource())) {
                continue;
            }

            $prefix = (string) ($this->recordPrefixes[$alias] ?? '');
            if (!preg_match('/^[a-z]+$/', $prefix) || isset($taken[$prefix])) {
                $prefix = '';
            }
            $taken[$prefix] = true;

            $sources[] = ['alias' => $alias, 'label' => (string) __($label), 'prefix' => $prefix];
        }

        return $sources;
    }

    /**
     * The localStorage key for this admin's pins and recents, or '' when no admin is logged in.
     *
     * Per user because two admins can share a browser, and one admin's history is not another's.
     *
     * @return string
     */
    public function getStorageKey(): string
    {
        $user = $this->authSession->getUser();
        $id = $user !== null ? (int) $user->getId() : 0;

        return $id > 0 ? 'nebula.palette.' . $id : '';
    }

    public function getConfigJson(): string
    {
        return json_encode(
            [
                'items' => $this->getItems(),
                'sources' => $this->getRecordSources(),
                'searchUrl' => $this->urlBuilder->getUrl('nebula/selection/search'),
                'resolveUrl' => $this->urlBuilder->getUrl('nebula/selection/resolve'),
                'jumpUrl' => $this->urlBuilder->getUrl('nebula/selection/jump'),
                'jumpLabel' => (string) __('Exact matches'),
                'storageKey' => $this->getStorageKey(),
                'minChars' => self::MIN_QUERY_LENGTH,
                'perSource' => self::RESULTS_PER_SOURCE,
            ],
            JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
        );
    }

    /**
     * Runs the registered filters in key order, so the result does not depend on module load order.
     *
     * @param array<int, array{label: string, path: string, url: string}> $items
     * @return array<int, array{label: string, path: string, url: string}>
     */
    private function applyItemFilters(array $items): array
    {
        $filters = $this->itemFilters;
        ksort($filters, SORT_STRING);

        $user = $this->authSession->getUser();
        $userId = $user !== null ? (int) $user->getId() : 0;

        foreach ($filters as $filter) {
            if ($filter instanceof PaletteItemFilterInterface) {
                $items = array_values($filter->filter($items, $userId));
            }
        }

        return $items;
    }

    /**
     * @param array<int, string> $trail
     * @param array<int, array{label: string, path: string, url: string}> $out
     */
    private function collect(Menu $menu, array $trail, array &$out): void
    {
        /** @var \Magento\Backend\Model\Menu\Filter\Iterator $iterator */
        $iterator = $this->iteratorFactory->create(['iterator' => $menu->getIterator()]);

        foreach ($iterator as $item) {
            if (!$item instanceof Item) {
                continue;
            }

            $title = (string) $item->getTitle();

            if ($item->hasChildren()) {
                $children = $item->getChildren();
                if ($children !== null) {
                    $this->collect($children, [...$trail, $title], $out);
                }
                continue;
            }

            $url = $this->withSecretKey((string) $item->getUrl());

            // A branch with no children left after ACL filtering, or a label-only
            // entry. Nothing to navigate to, so nothing to offer.
            if ($url === '' || $url === '#') {
                continue;
            }

            $out[] = [
                'label' => $title,
                'path' => implode(' › ', $trail),
                'url' => $url,
            ];
        }
    }

    /**
     * Replaces the secret key placeholder in a menu item URL with this session's key.
     *
     * `Menu\Item::getUrl()` returns `key/$route/controller/action$`, so core can cache the menu HTML
     * across sessions; only {@see \Magento\Backend\Block\Menu} fills it in. A URL that keeps the
     * placeholder is redirected to the startup page.
     *
     * @param string $url
     * @return string
     */
    private function withSecretKey(string $url): string
    {
        return (string) preg_replace_callback(
            '#/' . UrlInterface::SECRET_KEY_PARAM_NAME . '/\$([^/$]+)/([^/$]+)/([^/$]+)\$#',
            fn (array $match): string => '/' . UrlInterface::SECRET_KEY_PARAM_NAME . '/'
                . $this->urlBuilder->getSecretKey(
                    $this->routeConfig->getRouteByFrontName($match[1]) ?: $match[1],
                    $match[2],
                    $match[3]
                ),
            $url
        );
    }

    /**
     * Every config section and group the current role may open.
     *
     * The URL is the section page plus `#row_<section>_<group>`, which is the id
     * `Config\Block\System\Config\Form` gives each group's wrapper (its `_generateElementId()`
     * turns `sales/gift_options` into `sales_gift_options`, and the row wrapper prefixes `row_`).
     * Verified against a rendered page rather than assumed, because a fragment that points at
     * nothing scrolls nowhere and says nothing about it.
     *
     * Nebula renders each group as a COLLAPSED `<details>`, so the fragment alone would land the
     * user on a closed accordion. `ts/components/config-deep-link.ts` opens the targeted one.
     *
     * @param array<int, array{label: string, path: string, url: string}> $out
     */
    private function collectConfig(array &$out): void
    {
        $root = (string) __('Configuration');

        foreach ($this->configStructure->getTabs() as $tab) {
            // getTabs() is typed as the generic element interface, and only a COMPOSITE element
            // has getChildren(). Every tab is one in practice, so this narrows a type rather than
            // guarding against a real case, and an element with no children has nothing to list.
            if (!$tab instanceof AbstractComposite) {
                continue;
            }

            $tabLabel = (string) $tab->getLabel();

            foreach ($tab->getChildren() as $section) {
                // Same type narrowing as the tab above. isVisible() folds in isAllowed() against
                // the section's ACL resource.
                if (!$section instanceof AbstractComposite || !$section->isVisible()) {
                    continue;
                }

                $sectionId = (string) $section->getId();
                $sectionLabel = (string) $section->getLabel();
                $sectionUrl = $this->urlBuilder->getUrl(
                    'adminhtml/system_config/edit',
                    ['section' => $sectionId]
                );

                $out[] = [
                    'label' => $sectionLabel,
                    'path' => $root . ' › ' . $tabLabel,
                    'url' => $sectionUrl,
                ];

                foreach ($section->getChildren() as $group) {
                    if (!$group->isVisible()) {
                        continue;
                    }

                    $out[] = [
                        'label' => (string) $group->getLabel(),
                        'path' => $root . ' › ' . $tabLabel . ' › ' . $sectionLabel,
                        'url' => $sectionUrl . '#row_' . str_replace('/', '_', (string) $group->getPath()),
                    ];
                }
            }
        }
    }
}
