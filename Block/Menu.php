<?php

declare(strict_types=1);

namespace Nebula\Core\Block;

use Composer\InstalledVersions;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\Menu\Config as MenuConfig;
use Magento\Backend\Model\Menu\Filter\IteratorFactory;
use Magento\Backend\Model\Menu\Item;
use Magento\Backend\Model\UrlInterface as BackendUrlInterface;
use Magento\Framework\App\Route\ConfigInterface as RouteConfigInterface;
use Magento\Framework\Locale\ResolverInterface as LocaleResolverInterface;
use Nebula\Core\Api\V1\MenuCacheKeyPartProviderInterface;
use Nebula\Core\Api\V1\MenuPositionResolverInterface;
use Nebula\Core\Model\Config\Source\MenuPosition;
use Nebula\Core\Model\Menu\MenuIconRegistry;
use Nebula\Menu\Model\PinnedItems;

/**
 * @phpstan-type MenuNode array{
 *     id: string,
 *     title: string,
 *     url: string,
 *     hasChildren: bool,
 *     isActive: bool,
 *     isActiveParent: bool,
 *     badge: int|null,
 *     children: list<array<string, mixed>>
 * }
 */
class Menu extends \Magento\Backend\Block\Menu
{
    private const NEBULA_PACKAGE = 'nebula/admin';

    private const DEFAULT_TEMPLATE = 'Magento_Backend::menu.phtml';

    private const POSITION_TEMPLATES = [
        MenuPosition::SIDEBAR => self::DEFAULT_TEMPLATE,
        MenuPosition::TOP => 'Magento_Backend::menu_horizontal.phtml',
        MenuPosition::MAGENTO => 'Magento_Backend::menu_magento.phtml',
    ];

    /** @var array<string, string> position => template, the core three plus whatever di adds */
    private array $positionTemplates;

    /** @var array<string, int>|null memoised menu badge counts */
    private ?array $menuBadges = null;

    public function __construct(
        Context $context,
        BackendUrlInterface $url,
        IteratorFactory $iteratorFactory,
        Session $authSession,
        MenuConfig $menuConfig,
        LocaleResolverInterface $localeResolver,
        private readonly MenuPositionResolverInterface $positionResolver,
        private readonly PinnedItems $pinnedItems,
        private readonly MenuIconRegistry $iconRegistry,
        private readonly array $badgeProviders = [],
        array $positionTemplates = [],
        private readonly array $cacheKeyProviders = [],
        array $data = [],
        ?\Magento\Backend\Block\MenuItemChecker $menuItemChecker = null,
        ?\Magento\Backend\Block\AnchorRenderer $anchorRenderer = null,
        ?RouteConfigInterface $routeConfig = null
    ) {
        parent::__construct(
            $context,
            $url,
            $iteratorFactory,
            $authSession,
            $menuConfig,
            $localeResolver,
            $data,
            $menuItemChecker,
            $anchorRenderer,
            $routeConfig
        );
        $this->positionTemplates = array_replace(self::POSITION_TEMPLATES, $positionTemplates);
    }

    protected function _beforeToHtml(): self
    {
        // This block is the authoritative switch: it forces the template from the resolved
        // position, overriding whatever a layout handle set. Every position needs an entry in
        // `positionTemplates`: a new value that only ships a layout handle would still render as
        // the sidebar, because the default wins.
        $expectedTemplate = $this->positionTemplates[$this->positionResolver->getPosition()] ?? self::DEFAULT_TEMPLATE;

        if ((string) $this->getTemplate() !== $expectedTemplate) {
            $this->setTemplate($expectedTemplate);
        }

        return parent::_beforeToHtml();
    }

    /**
     * **Every value this block's output depends on has to be in here.** The parent caches the
     * rendered HTML for a day keyed only on admin_top_nav + active item + user id + locale, so
     * anything else that changes what renders changes nothing the cache can see, and the sidebar
     * keeps serving yesterday's markup with no error anywhere. That has been found three times, one
     * value at a time: pinned items, menu position, and the upgrade prompts switch. Add the fourth
     * here in the same breath as the feature that reads it, rather than after somebody reports a
     * sidebar that will not change.
     *
     * The key is no longer the only mechanism, and a fifth value may not need a line here at all.
     * `Nebula\Core\Model\Menu\SidebarCache` drops the whole rendered sidebar when config or
     * permissions change, which covers what cannot be enumerated: any `dependsOnConfig` path a
     * module invents, and the ACL, which is not a scalar this method could read cheaply. Keep the
     * key for values that are cheap to name here — it is precise and costs no other user's entry —
     * and leave the rest to the clean.
     */
    public function getCacheKeyInfo()
    {
        $info = parent::getCacheKeyInfo();
        $info[] = 'pinned:' . md5(implode(',', $this->pinnedItems->getPinnedIds()));
        // The rendered template depends on menu_position (_beforeToHtml), but the
        // parent key does not encode it — so a mode switch would keep serving the
        // previously rendered menu until an unrelated cache flush. Fold it in.
        $info[] = 'menupos:' . $this->positionResolver->getPosition();
        // The parent key encodes the active item the CONTROLLER declared, and
        // getNebulaMenuData() may resolve a different one from the requested URL
        // (see resolveActiveItemByUrl). Order view and invoice view both declare
        // Magento_Sales::sales_order, so without this they share one cache entry and
        // whichever rendered first decides what the other highlights — measured:
        // the order page lit Invoices. Fold in what actually gets rendered.
        $info[] = 'activeurl:' . $this->resolveActiveItemByUrl($this->getMenuModel());

        return array_merge($info, $this->getProvidedCacheKeyParts());
    }

    /**
     * Key parts from `cacheKeyProviders`, in argument name order so the key does not depend on the
     * order modules were loaded in.
     *
     * @return list<string>
     */
    private function getProvidedCacheKeyParts(): array
    {
        $providers = $this->cacheKeyProviders;
        ksort($providers);

        $parts = [];
        foreach ($providers as $name => $provider) {
            if (!$provider instanceof MenuCacheKeyPartProviderInterface) {
                continue;
            }
            $part = $provider->getCacheKeyPart();
            if ($part !== '') {
                $parts[] = $name . ':' . $part;
            }
        }

        return $parts;
    }

    /**
     * Render the icon HTML for a menu item id. Falls through to the
     * configured default when the id has no specific entry, so the sidebar
     * never has visually empty slots. The `$extra` parameter carries slot-
     * specific styling (sizing, opacity, alignment) so the registry can
     * stay free of layout concerns.
     */
    public function renderIcon(string $itemId, string $extra = ''): string
    {
        return $this->iconRegistry->render($itemId, $extra);
    }

    public function hasIcon(string $itemId): bool
    {
        return $this->iconRegistry->hasIcon($itemId);
    }

    /**
     * The sidebar footer's version line, read from the installed package.
     *
     * @return string Empty when the package is not known to Composer, so the template shows nothing.
     */
    public function getNebulaVersionLabel(): string
    {
        try {
            $version = InstalledVersions::isInstalled(self::NEBULA_PACKAGE)
                ? (string) InstalledVersions::getPrettyVersion(self::NEBULA_PACKAGE)
                : '';
        } catch (\Throwable) {
            return '';
        }

        if ($version === '') {
            return '';
        }

        return 'Nebula ' . (ctype_digit($version[0]) ? 'v' : '') . $version;
    }

    /**
     * Get menu tree + pinned items data for the template.
     *
     * Stable under the `Api\V1` policy: after plugins may remap it, so a change to this shape is breaking.
     *
     * @return array{
     *     items: list<MenuNode>,
     *     activeParents: list<string>,
     *     activeId: string,
     *     pinnedItems: list<MenuNode>,
     *     pinnedIds: list<string>,
     *     pinUrl: string
     * }
     */
    public function getNebulaMenuData(): array
    {
        $menu = $this->getMenuModel();
        $activeItem = $this->getActiveItemModel();
        $activeId = $activeItem ? $activeItem->getId() : '';

        // The active item is whatever the controller declared with
        // `_setActiveMenu()`, and a controller that was FORWARDED to declares it
        // for the page it was forwarded from. `sales/invoice/view` forwards to
        // `sales/order_invoice/view`, whose core controller declares
        // `Magento_Sales::sales_order` — right when an invoice is reached from its
        // order, wrong for the invoice-first routes Nebula mounts, where the
        // sidebar lit Orders on every invoice, shipment and credit-memo page.
        //
        // So a menu item whose action matches the URL that was actually REQUESTED
        // wins over the one the forwarded-to controller named. Exact matches only:
        // a prefix match here would let a coincidence outrank a controller that
        // genuinely knows better.
        $byUrl = $this->resolveActiveItemByUrl($menu);
        if ($byUrl !== '') {
            $activeId = $byUrl;
        }

        // Fallback: if neither the controller nor the URL named an item,
        // match the current request path against menu item actions ourselves
        if ($activeId === '') {
            $activeId = $this->resolveActiveItemByRequest($menu);
        }

        $activeParents = [];
        if ($activeId) {
            foreach ($menu->getParentItems($activeId) as $parent) {
                $activeParents[] = $parent->getId();
            }
            // Also include the active item itself if it's a parent section
            $resolvedItem = $menu->get($activeId);
            if ($resolvedItem && $resolvedItem->hasChildren()) {
                $activeParents[] = $activeId;
            }
        }

        $items = $this->buildMenuTree($menu, $activeId, $activeParents);

        $pinnedIds = $this->pinnedItems->getPinnedIds();

        // Collect pinned item data from the full tree
        $pinnedItems = [];
        $allLeafs = $this->collectLeafItems($items);
        foreach ($pinnedIds as $pinnedId) {
            if (isset($allLeafs[$pinnedId])) {
                $pinnedItems[] = $allLeafs[$pinnedId];
            }
        }

        $pinUrl = $this->getUrl('nebula/menupin', ['_nosecret' => true]);

        return [
            'items' => $items,
            'activeParents' => $activeParents,
            'activeId' => $activeId,
            'pinnedItems' => $pinnedItems,
            'pinnedIds' => $pinnedIds,
            'pinUrl' => $pinUrl,
        ];
    }

    /**
     * Find the menu item whose action is exactly the route the browser asked for.
     *
     * Admin URLs are `<frontName>/<route>/<controller>/<action>/...`, so segments
     * one and two are the route path a menu item declares. This reads the ORIGINAL
     * path info rather than the request's module/controller, because those report
     * where a forward ended up, and the menu should follow where the merchant
     * clicked.
     */
    private function resolveActiveItemByUrl(\Magento\Backend\Model\Menu $menu): string
    {
        $path = trim((string) $this->getRequest()->getOriginalPathInfo(), '/');
        $segments = explode('/', $path);
        if (count($segments) < 3) {
            return '';
        }

        $candidate = $this->normalizeAdminPath($segments[1] . '/' . $segments[2]);
        $match = '';
        $this->walkMenu($menu, function (Item $item) use ($candidate, &$match): void {
            if ($match !== '') {
                return;
            }
            if ($this->normalizeAdminPath(trim((string) $item->getAction(), '/')) === $candidate) {
                $match = $item->getId();
            }
        });

        return $match;
    }

    /**
     * Match the current request against menu item actions to find the active item.
     * Handles the case where Magento's built-in resolver can't match re-created Nebula menu items.
     */
    private function resolveActiveItemByRequest(\Magento\Backend\Model\Menu $menu): string
    {
        $request = $this->getRequest();
        $requestParts = [
            $request->getModuleName(),
            $request->getControllerName(),
            $request->getActionName(),
        ];

        // Magento admin URLs route as <frontName>/<route>/<controller>/<action>.
        // `$request->getModuleName()` returns the *route* segment — which is
        // usually "admin" (e.g. "admin/cache/index"). The matching menu XML,
        // however, declares actions with the logical *area* prefix
        // "adminhtml/..." (e.g. "adminhtml/cache"). Normalize both sides so
        // the first segment is a shared sentinel before comparing.
        $fullPath = $this->normalizeAdminPath(implode('/', $requestParts));
        $controllerPath = $this->normalizeAdminPath($requestParts[0] . '/' . $requestParts[1]);

        $bestMatch = '';
        $bestMatchLength = 0;

        $this->walkMenu($menu, function (Item $item) use ($fullPath, $controllerPath, &$bestMatch, &$bestMatchLength) {
            $action = $this->normalizeAdminPath(trim((string) $item->getAction(), '/'));
            if ($action === '') {
                return;
            }

            // Exact match on full path or controller path
            if ($action === $fullPath || $action === $controllerPath) {
                if (strlen($action) > $bestMatchLength) {
                    $bestMatch = $item->getId();
                    $bestMatchLength = strlen($action);
                }
                return;
            }

            // Prefix match: "catalog/product" matches "catalog/product_attribute"
            if (str_starts_with($controllerPath, $action) || str_starts_with($fullPath, $action)) {
                if (strlen($action) > $bestMatchLength) {
                    $bestMatch = $item->getId();
                    $bestMatchLength = strlen($action);
                }
            }
        });

        return $bestMatch;
    }

    /**
     * Collapse the many variants of the admin route prefix — "admin",
     * "adminhtml", the configured admin frontName — onto a single sentinel
     * so request paths and menu action attributes compare apples-to-apples.
     */
    private function normalizeAdminPath(string $path): string
    {
        $path = rtrim($path, '/');
        if ($path === '') {
            return '';
        }
        $parts = explode('/', $path, 2);
        if (in_array($parts[0], ['adminhtml', 'admin'], true)) {
            $parts[0] = 'adminhtml';
        }
        return implode('/', $parts);
    }

    /**
     * Recursively walk all menu items and call a callback for each leaf.
     */
    private function walkMenu(iterable $items, callable $callback): void
    {
        foreach ($items as $item) {
            /** @var \Magento\Backend\Model\Menu\Item $item */
            if ($item->hasChildren()) {
                $this->walkMenu($item->getChildren(), $callback);
            } else {
                $callback($item);
            }
        }
    }

    /**
     * Recursively collect all leaf (non-parent) items as a flat map.
     */
    private function collectLeafItems(array $items): array
    {
        $leafs = [];
        foreach ($items as $item) {
            if (!$item['hasChildren']) {
                $leafs[$item['id']] = $item;
            }
            if (!empty($item['children'])) {
                $leafs = array_merge($leafs, $this->collectLeafItems($item['children']));
            }
        }

        return $leafs;
    }

    /**
     * Recursively build menu tree as plain arrays.
     */
    /**
     * Aggregate live menu-item badge counts from the registered providers,
     * memoised per request. Any provider throwing is skipped so a bad badge
     * source never breaks the whole menu.
     *
     * @return array<string, int>
     */
    private function getMenuBadges(): array
    {
        if ($this->menuBadges !== null) {
            return $this->menuBadges;
        }

        $badges = [];
        foreach ($this->badgeProviders as $provider) {
            if (!$provider instanceof \Nebula\Core\Api\V1\MenuBadgeProviderInterface) {
                continue;
            }
            try {
                foreach ($provider->getBadges() as $itemId => $count) {
                    $count = (int) $count;
                    if ($count > 0) {
                        $badges[(string) $itemId] = $count;
                    }
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $this->menuBadges = $badges;
    }

    /**
     * Build the tree the template renders, through the filter core uses.
     *
     * `_getMenuIterator()` wraps the menu in `Magento\Backend\Model\Menu\Filter\Iterator`, whose
     * `accept()` drops an item that `isDisabled()` or fails `isAllowed()`. Walking the menu raw, as
     * this did, means `dependsOnConfig` is inert, a role is shown entries it cannot open, and an
     * uninstalled `dependsOnModule` target is advertised (#250).
     *
     * The other walks in this class stay unfiltered on purpose: the two active-item resolvers decide
     * what is highlighted rather than what is offered, and both feed `getCacheKeyInfo()`.
     */
    private function buildMenuTree(\Magento\Backend\Model\Menu $menu, string $activeId, array $activeParents): array
    {
        $result = [];

        foreach ($this->_getMenuIterator($menu) as $menuItem) {
            /** @var \Magento\Backend\Model\Menu\Item $menuItem */
            $itemId = $menuItem->getId();
            $hasChildren = $menuItem->hasChildren();

            $badges = $this->getMenuBadges();

            $node = [
                'id' => $itemId,
                'title' => (string) $menuItem->getTitle(),
                'url' => $menuItem->getUrl(),
                'hasChildren' => $hasChildren,
                'isActive' => $itemId === $activeId,
                'isActiveParent' => in_array($itemId, $activeParents),
                'badge' => $badges[$itemId] ?? null,
                'children' => [],
            ];

            if ($hasChildren) {
                $node['children'] = $this->buildMenuTree(
                    $menuItem->getChildren(),
                    $activeId,
                    $activeParents
                );

                // A parent whose children all filtered away. Core renders one anyway and gets away
                // with it, because there a parent is an anchor to its first child. Here it is a
                // button with no href, so it would be a control that opens an empty list — and
                // rendering it inert would still name a section the role cannot reach, which is the
                // disclosure the filter above exists to close.
                if ($node['children'] === []) {
                    continue;
                }
            }

            $result[] = $node;
        }

        return $result;
    }
}
