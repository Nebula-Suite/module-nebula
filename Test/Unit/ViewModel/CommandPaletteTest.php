<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\ViewModel;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Backend\Model\Menu;
use Magento\Backend\Model\Menu\Config as MenuConfig;
use Magento\Backend\Model\Menu\Filter\IteratorFactory;
use Magento\Backend\Model\Menu\Item;
use Magento\Backend\Model\UrlInterface;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Group;
use Magento\Config\Model\Config\Structure\Element\Section;
use Magento\Config\Model\Config\Structure\Element\Tab;
use Magento\Framework\App\Route\ConfigInterface as RouteConfig;
use Magento\Framework\AuthorizationInterface;
use Magento\User\Model\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Nebula\Core\ViewModel\CommandPalette;
use Nebula\Component\Api\V1\SelectionSourceInterface;
use Nebula\Component\Model\Selection\SelectionSourceRegistry;
use Nebula\Core\Api\V1\PaletteItemFilterInterface;

/**
 * Flattening rules for the Cmd-K palette.
 *
 * The ACL behaviour is NOT asserted here and deliberately so: it comes from
 * Magento's own Menu\Filter\Iterator, and a unit test that mocks the iterator
 * would only prove the mock filters. It is covered where it can actually be
 * observed — tests/playwright/specs/role-templates.spec.ts asserts a Sales
 * Supervisor finds Credit Memos in the palette and an Analyst does not, against
 * two real roles and a real menu, and removing the filter turns it red.
 *
 * What is worth pinning down here is the shape: leaves only, breadcrumbs built
 * from the branches above them, and no entry that cannot be navigated to.
 *
 * The CONFIG half is different, and its ACL rule IS asserted here. That check is a direct call to
 * `Section::isVisible()` in our own loop rather than something Magento does for us, so a test can
 * observe it without the mock proving itself. It matters: the palette listing a section the role
 * cannot open would be a second ACL implementation, and the second one always drifts.
 *
 * The RECORD half is asserted for the same reason: the filter is a loop in this class, and what it
 * must prove is that the resource it asks about is the one the SOURCE declares rather than one
 * restated in configuration. A mock source that returns a resource nobody asked about would leave
 * that assertion green, so the test denies a specific resource and expects that specific alias to
 * disappear.
 *
 * What a unit test still cannot settle is whether the real ACL agrees and whether the endpoint
 * refuses the source it was not asked to answer for. That needs a role that lacks the resource →
 * an integration run with that role.
 */
class CommandPaletteTest extends TestCase
{
    private function item(string $title, string $url, ?Menu $children = null): Item
    {
        $item = $this->createMock(Item::class);
        $item->method('getTitle')->willReturn($title);
        $item->method('getUrl')->willReturn($url);
        $item->method('hasChildren')->willReturn($children !== null);
        $item->method('getChildren')->willReturn($children);

        return $item;
    }

    /**
     * @param array<int, Item> $items
     */
    private function menu(array $items): Menu
    {
        $menu = $this->createMock(Menu::class);
        $menu->method('getIterator')->willReturn(new \ArrayIterator($items));

        return $menu;
    }

    /**
     * The real IteratorFactory wraps an iterator in the ACL filter; here it
     * passes the iterator straight through, so these tests are about shape only.
     */
    private function palette(Menu $root): CommandPalette
    {
        $config = $this->createMock(MenuConfig::class);
        $config->method('getMenu')->willReturn($root);

        $factory = $this->createMock(IteratorFactory::class);
        $factory->method('create')->willReturnCallback(
            static fn (array $args) => $args['iterator']
        );

        return new CommandPalette(
            $config,
            $factory,
            $this->structure([]),
            $this->urlBuilder(),
            $this->registry([]),
            $this->authorization([]),
            $this->session(7),
            $this->routeConfig()
        );
    }

    /**
     * A registry of [alias => aclResource].
     *
     * @param array<string, string> $sources
     */
    private function registry(array $sources): SelectionSourceRegistry
    {
        $registry = $this->createMock(SelectionSourceRegistry::class);
        $registry->method('has')->willReturnCallback(
            static fn (string $alias): bool => isset($sources[$alias])
        );
        $registry->method('get')->willReturnCallback(
            function (string $alias) use ($sources): SelectionSourceInterface {
                $source = $this->createMock(SelectionSourceInterface::class);
                $source->method('getAclResource')->willReturn($sources[$alias]);

                return $source;
            }
        );

        return $registry;
    }

    /**
     * Allows everything except the resources named.
     *
     * @param array<int, string> $denied
     */
    private function authorization(array $denied): AuthorizationInterface
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn ($resource): bool => !in_array($resource, $denied, true)
        );

        return $authorization;
    }

    /** A config tree of [tabLabel => [Section, ...]]. */
    private function structure(array $tabs): Structure
    {
        $structure = $this->createMock(Structure::class);
        $structure->method('getTabs')->willReturn(new \ArrayIterator(array_map(
            function (array $spec): Tab {
                $tab = $this->createMock(Tab::class);
                $tab->method('getLabel')->willReturn($spec['label']);
                $tab->method('getChildren')->willReturn(new \ArrayIterator($spec['sections']));

                return $tab;
            },
            $tabs
        )));

        return $structure;
    }

    private function section(string $id, string $label, bool $visible, array $groups = []): Section
    {
        $section = $this->createMock(Section::class);
        $section->method('getId')->willReturn($id);
        $section->method('getLabel')->willReturn($label);
        $section->method('isVisible')->willReturn($visible);
        $section->method('getChildren')->willReturn(new \ArrayIterator($groups));

        return $section;
    }

    private function group(string $path, string $label, bool $visible = true): Group
    {
        $group = $this->createMock(Group::class);
        $group->method('getPath')->willReturn($path);
        $group->method('getLabel')->willReturn($label);
        $group->method('isVisible')->willReturn($visible);

        return $group;
    }

    /**
     * A session whose user has the given id, or no user at all for null.
     *
     * `getUser()` is not declared on the session; it resolves through `__call`, so a stub cannot
     * override it and the double is a subclass.
     *
     * @param int|null $userId
     * @return AuthSession
     */
    private function session(?int $userId): AuthSession
    {
        $user = null;
        if ($userId !== null) {
            $user = $this->createMock(User::class);
            $user->method('getId')->willReturn($userId);
        }

        return new class ($user) extends AuthSession {
            public function __construct(private readonly ?User $stubUser)
            {
            }

            public function getUser(): ?User
            {
                return $this->stubUser;
            }
        };
    }

    private function urlBuilder(): UrlInterface
    {
        $url = $this->createMock(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $route, ?array $params = null) => isset($params['section'])
                ? 'https://admin/' . $route . '/section/' . $params['section'] . '/'
                : 'https://admin/' . $route . '/'
        );
        $url->method('getSecretKey')->willReturnCallback(
            static fn (string $route, string $controller, string $action): string
                => 'hash-' . $route . '-' . $controller . '-' . $action
        );

        return $url;
    }

    /** Knows one route whose id differs from its front name: `shopfront` is route `shop_route`. */
    private function routeConfig(): RouteConfig
    {
        $config = $this->createMock(RouteConfig::class);
        $config->method('getRouteByFrontName')->willReturnCallback(
            static fn (string $frontName): string|false => $frontName === 'shopfront' ? 'shop_route' : false
        );

        return $config;
    }

    /** A palette with no menu at all, so only the config half is under test. */
    private function configPalette(array $tabs): CommandPalette
    {
        $config = $this->createMock(MenuConfig::class);
        $config->method('getMenu')->willReturn($this->menu([]));

        $factory = $this->createMock(IteratorFactory::class);
        $factory->method('create')->willReturnCallback(static fn (array $a) => $a['iterator']);

        return new CommandPalette(
            $config,
            $factory,
            $this->structure($tabs),
            $this->urlBuilder(),
            $this->registry([]),
            $this->authorization([]),
            $this->session(7),
            $this->routeConfig()
        );
    }

    /**
     * A palette with one menu leaf and the given record sources.
     *
     * @param array<string, string> $registered alias => acl resource
     * @param array<string, string> $declared   alias => group label
     * @param array<int, string>    $denied     acl resources this role does not hold
     * @param array<string, string> $prefixes   alias => limiter keyword
     */
    private function recordPalette(
        array $registered,
        array $declared,
        array $denied = [],
        array $prefixes = []
    ): CommandPalette {
        $config = $this->createMock(MenuConfig::class);
        $config->method('getMenu')->willReturn(
            $this->menu([$this->item('Dashboard', 'https://admin/dashboard/')])
        );

        $factory = $this->createMock(IteratorFactory::class);
        $factory->method('create')->willReturnCallback(static fn (array $a) => $a['iterator']);

        return new CommandPalette(
            $config,
            $factory,
            $this->structure([]),
            $this->urlBuilder(),
            $this->registry($registered),
            $this->authorization($denied),
            $this->session(7),
            $this->routeConfig(),
            $declared,
            $prefixes
        );
    }

    public function testALeafBecomesOneEntry(): void
    {
        $palette = $this->palette($this->menu([
            $this->item('Dashboard', 'https://admin/dashboard/'),
        ]));

        self::assertSame(
            [['label' => 'Dashboard', 'path' => '', 'url' => 'https://admin/dashboard/']],
            $palette->getItems()
        );
    }

    public function testABranchContributesItsTitleAsTheBreadcrumbRatherThanAnEntry(): void
    {
        // "Sales" itself is not somewhere you can go; it is how you tell two
        // pages called "Orders" apart.
        $palette = $this->palette($this->menu([
            $this->item('Sales', '', $this->menu([
                $this->item('Operations', '', $this->menu([
                    $this->item('Orders', 'https://admin/sales/order/'),
                ])),
            ])),
        ]));

        self::assertSame(
            [['label' => 'Orders', 'path' => 'Sales › Operations', 'url' => 'https://admin/sales/order/']],
            $palette->getItems()
        );
    }

    public function testAnItemWithNoUrlIsNotOffered(): void
    {
        // A branch whose children were all filtered out, or a label-only entry.
        // Listing it would offer a destination that goes nowhere.
        $palette = $this->palette($this->menu([
            $this->item('Empty section', ''),
            $this->item('Placeholder', '#'),
            $this->item('Real', 'https://admin/real/'),
        ]));

        self::assertSame(['Real'], array_column($palette->getItems(), 'label'));
    }

    #[DataProvider('menuUrls')]
    public function testAMenuUrlCarriesTheSessionsSecretKey(string $menuUrl, string $expected): void
    {
        $palette = $this->palette($this->menu([$this->item('Blocks', $menuUrl)]));

        self::assertSame([$expected], array_column($palette->getItems(), 'url'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function menuUrls(): array
    {
        return [
            'placeholder' => [
                'https://admin/cms/block/index/key/$cms/block/index$/',
                'https://admin/cms/block/index/key/hash-cms-block-index/',
            ],
            'placeholder naming a front name' => [
                'https://admin/shopfront/item/index/key/$shopfront/item/index$/',
                'https://admin/shopfront/item/index/key/hash-shop_route-item-index/',
            ],
            'secret keys off' => [
                'https://admin/cms/block/',
                'https://admin/cms/block/',
            ],
        ];
    }

    public function testTheFlattenedListIsMemoised(): void
    {
        $config = $this->createMock(MenuConfig::class);
        // Walking the menu twice per page render would be wasted work; getMenu()
        // must be asked exactly once however many times the template reads it.
        $config->expects(self::once())->method('getMenu')->willReturn(
            $this->menu([$this->item('Dashboard', 'https://admin/dashboard/')])
        );

        $factory = $this->createMock(IteratorFactory::class);
        $factory->method('create')->willReturnCallback(static fn (array $a) => $a['iterator']);

        $palette = new CommandPalette(
            $config,
            $factory,
            $this->structure([]),
            $this->urlBuilder(),
            $this->registry([]),
            $this->authorization([]),
            $this->session(7),
            $this->routeConfig()
        );

        $palette->getItems();
        $palette->getItems();
        $palette->getConfigJson();
    }

    public function testTheConfigJsonIsValidAndCarriesTheItems(): void
    {
        $palette = $this->palette($this->menu([
            $this->item('Orders', 'https://admin/sales/order/'),
        ]));

        $decoded = json_decode($palette->getConfigJson(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('Orders', $decoded['items'][0]['label']);
    }

    public function testAConfigSectionAndItsGroupsAreBothOffered(): void
    {
        // "Stores › Configuration" is one menu item, so without this the ~1,500 settings behind it
        // are unreachable by search. Someone looking for gift messages typed "gift" and got
        // nothing, which is what prompted this.
        $palette = $this->configPalette([[
            'label' => 'Sales',
            'sections' => [
                $this->section('sales', 'Sales', true, [
                    $this->group('sales/gift_options', 'Gift Options'),
                ]),
            ],
        ]]);

        self::assertSame(
            [
                [
                    'label' => 'Sales',
                    'path' => 'Configuration › Sales',
                    'url' => 'https://admin/adminhtml/system_config/edit/section/sales/',
                ],
                [
                    'label' => 'Gift Options',
                    'path' => 'Configuration › Sales › Sales',
                    'url' => 'https://admin/adminhtml/system_config/edit/section/sales/#row_sales_gift_options',
                ],
            ],
            $palette->getItems()
        );
    }

    public function testASectionTheRoleCannotOpenIsNeverMentioned(): void
    {
        // isVisible() folds in isAllowed() against the section's ACL resource. A hidden section
        // must take its groups with it: leaking "Payment Methods › Credentials" as a searchable
        // label tells an unauthorised admin what exists, even if the click would be refused.
        $palette = $this->configPalette([[
            'label' => 'Sales',
            'sections' => [
                $this->section('payment', 'Payment Methods', false, [
                    $this->group('payment/credentials', 'Credentials'),
                ]),
                $this->section('sales', 'Sales', true),
            ],
        ]]);

        self::assertSame(['Sales'], array_column($palette->getItems(), 'label'));
    }

    public function testAnInvisibleGroupIsSkippedWithoutHidingItsSection(): void
    {
        $palette = $this->configPalette([[
            'label' => 'Sales',
            'sections' => [
                $this->section('sales', 'Sales', true, [
                    $this->group('sales/hidden', 'Hidden', false),
                    $this->group('sales/gift_options', 'Gift Options'),
                ]),
            ],
        ]]);

        self::assertSame(['Sales', 'Gift Options'], array_column($palette->getItems(), 'label'));
    }

    public function testADeclaredRecordSourceIsOfferedUnderItsGroupLabel(): void
    {
        $palette = $this->recordPalette(
            ['customer' => 'Magento_Customer::manage'],
            ['customer' => 'Customers']
        );

        self::assertSame(
            [['alias' => 'customer', 'label' => 'Customers', 'prefix' => '']],
            $palette->getRecordSources()
        );
    }

    public function testADeclaredPrefixRidesOnItsSource(): void
    {
        $palette = $this->recordPalette(
            ['customer' => 'Magento_Customer::manage', 'sales_order' => 'Magento_Sales::actions_view'],
            ['customer' => 'Customers', 'sales_order' => 'Orders'],
            [],
            ['customer' => 'c', 'sales_order' => 'o']
        );

        self::assertSame(['c', 'o'], array_column($palette->getRecordSources(), 'prefix'));
    }

    public function testThePrefixOfASourceTheRoleLacksIsNeverListed(): void
    {
        $palette = $this->recordPalette(
            ['customer' => 'Magento_Customer::manage', 'sales_order' => 'Magento_Sales::actions_view'],
            ['customer' => 'Customers', 'sales_order' => 'Orders'],
            ['Magento_Sales::actions_view'],
            ['customer' => 'c', 'sales_order' => 'o']
        );

        self::assertSame(['c'], array_column($palette->getRecordSources(), 'prefix'));
    }

    public function testAMalformedOrRepeatedPrefixIsDropped(): void
    {
        // A repeat would make one keyword mean two sources; the first declared keeps it.
        $palette = $this->recordPalette(
            ['customer' => 'a', 'sales_order' => 'b', 'cms_page' => 'c'],
            ['customer' => 'Customers', 'sales_order' => 'Orders', 'cms_page' => 'Pages'],
            [],
            ['customer' => 'c', 'sales_order' => 'c', 'cms_page' => 'P 1']
        );

        self::assertSame(['c', '', ''], array_column($palette->getRecordSources(), 'prefix'));
    }

    public function testASourceWhoseResourceTheRoleLacksIsNeverQueried(): void
    {
        // The resource asked about is the one the SOURCE returns. Nothing in the palette's own
        // configuration names a permission, so there is no second declaration to drift from the
        // one the search endpoint checks.
        $palette = $this->recordPalette(
            ['customer' => 'Magento_Customer::manage', 'sales_order' => 'Magento_Sales::actions_view'],
            ['customer' => 'Customers', 'sales_order' => 'Orders'],
            ['Magento_Sales::actions_view']
        );

        self::assertSame(['customer'], array_column($palette->getRecordSources(), 'alias'));
    }

    public function testAnAliasWithNoRegisteredSourceIsDropped(): void
    {
        // A module can declare a palette group and have its source registration disabled under
        // it. Shipping the alias anyway buys a group that can only ever answer nothing.
        $palette = $this->recordPalette(
            ['customer' => 'Magento_Customer::manage'],
            ['customer' => 'Customers', 'cms_page' => 'Pages']
        );

        self::assertSame(['customer'], array_column($palette->getRecordSources(), 'alias'));
    }

    public function testTheConfigJsonCarriesTheSourcesAndTheSearchContract(): void
    {
        $palette = $this->recordPalette(
            ['customer' => 'Magento_Customer::manage'],
            ['customer' => 'Customers']
        );

        $decoded = json_decode($palette->getConfigJson(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('customer', $decoded['sources'][0]['alias']);
        // The template cannot fetch without these three, and a missing one fails silently as
        // "records never arrive" rather than as an error.
        self::assertNotSame('', $decoded['searchUrl']);
        self::assertGreaterThan(0, $decoded['minChars']);
        self::assertGreaterThan(0, $decoded['perSource']);
    }

    public function testTheGroupFragmentMatchesTheIdMagentoRendersForIt(): void
    {
        // Config\Block\System\Config\Form::_generateElementId() turns the group path into an id
        // by replacing slashes, and the row wrapper prefixes "row_". Get this wrong and the link
        // scrolls nowhere and says nothing about it.
        $palette = $this->configPalette([[
            'label' => 'Advanced',
            'sections' => [
                $this->section('dev', 'Developer', true, [
                    $this->group('dev/front_end_development_workflow', 'Frontend Workflow'),
                ]),
            ],
        ]]);

        self::assertStringEndsWith(
            '#row_dev_front_end_development_workflow',
            $palette->getItems()[1]['url']
        );
    }

    public function testPinsAndRecentsAreStoredUnderAKeyForThisAdmin(): void
    {
        $decoded = json_decode(
            $this->recordPalette([], [])->getConfigJson(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertSame('nebula.palette.7', $decoded['storageKey']);
        // Recent records are re-read through this endpoint rather than followed by their stored
        // URL, whose secret key belonged to an earlier session.
        self::assertSame('https://admin/nebula/selection/resolve/', $decoded['resolveUrl']);
    }

    public function testTheJumpEndpointIsShipped(): void
    {
        $decoded = json_decode(
            $this->recordPalette([], [])->getConfigJson(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        // Without it a pasted URL, increment id or SKU silently finds nothing.
        self::assertSame('https://admin/nebula/selection/jump/', $decoded['jumpUrl']);
        self::assertNotSame('', $decoded['jumpLabel']);
    }

    public function testWithoutAnAdminThereIsNoStorageKey(): void
    {
        $config = $this->createMock(MenuConfig::class);
        $config->method('getMenu')->willReturn($this->menu([]));
        $factory = $this->createMock(IteratorFactory::class);
        $factory->method('create')->willReturnCallback(static fn (array $a) => $a['iterator']);

        $palette = new CommandPalette(
            $config,
            $factory,
            $this->structure([]),
            $this->urlBuilder(),
            $this->registry([]),
            $this->authorization([]),
            $this->session(null),
            $this->routeConfig()
        );

        self::assertSame('', $palette->getStorageKey());
    }

    /**
     * @param array<string, PaletteItemFilterInterface> $filters
     */
    private function filteredPalette(array $filters, ?int $userId = 7): CommandPalette
    {
        $config = $this->createMock(MenuConfig::class);
        $config->method('getMenu')->willReturn($this->menu([
            $this->item('Orders', 'https://admin/orders/'),
            $this->item('Products', 'https://admin/products/'),
            $this->item('Cache', 'https://admin/cache/'),
        ]));
        $factory = $this->createMock(IteratorFactory::class);
        $factory->method('create')->willReturnCallback(static fn (array $a) => $a['iterator']);

        return new CommandPalette(
            $config,
            $factory,
            $this->structure([]),
            $this->urlBuilder(),
            $this->registry([]),
            $this->authorization([]),
            $this->session($userId),
            $this->routeConfig(),
            [],
            [],
            $filters
        );
    }

    private function dropping(string $label, ?array &$seenUser = null): PaletteItemFilterInterface
    {
        return new class ($label, $seenUser) implements PaletteItemFilterInterface {
            public function __construct(private readonly string $label, private ?array &$seen)
            {
            }

            public function filter(array $items, int $adminUserId): array
            {
                $this->seen[] = $adminUserId;

                return array_filter($items, fn (array $i): bool => $i['label'] !== $this->label);
            }
        };
    }

    public function testWithoutFiltersTheListIsUntouched(): void
    {
        self::assertSame(
            ['Orders', 'Products', 'Cache'],
            array_column($this->filteredPalette([])->getItems(), 'label')
        );
    }

    public function testAFilterRemovesEntriesAndTheListStaysSequential(): void
    {
        $items = $this->filteredPalette(['a' => $this->dropping('Products')])->getItems();

        self::assertSame([0, 1], array_keys($items));
        self::assertSame(['Orders', 'Cache'], array_column($items, 'label'));
    }

    public function testFiltersRunInKeyOrderWhateverTheDeclarationOrder(): void
    {
        $replace = new class implements PaletteItemFilterInterface {
            public function filter(array $items, int $adminUserId): array
            {
                return [['label' => 'Only', 'path' => '', 'url' => 'https://admin/only/']];
            }
        };

        // "b" replaces the list, "a" runs first and sees all three entries.
        $seen = [];
        $first = new class ($seen) implements PaletteItemFilterInterface {
            public function __construct(private array &$seen)
            {
            }

            public function filter(array $items, int $adminUserId): array
            {
                $this->seen[] = count($items);

                return $items;
            }
        };

        $items = $this->filteredPalette(['b' => $replace, 'a' => $first])->getItems();

        self::assertSame([3], $seen);
        self::assertSame(['Only'], array_column($items, 'label'));
    }

    public function testFiltersReceiveTheCurrentAdminId(): void
    {
        $seen = [];
        $this->filteredPalette(['a' => $this->dropping('Cache', $seen)], 42)->getItems();
        self::assertSame([42], $seen);

        $seen = [];
        $this->filteredPalette(['a' => $this->dropping('Cache', $seen)], null)->getItems();
        self::assertSame([0], $seen);
    }

    public function testFiltersRunOncePerRequest(): void
    {
        $seen = [];
        $palette = $this->filteredPalette(['a' => $this->dropping('Cache', $seen)]);
        $palette->getItems();
        $palette->getItems();

        self::assertCount(1, $seen);
    }

    public function testTheShippedConfigCarriesTheFilteredList(): void
    {
        $decoded = json_decode(
            $this->filteredPalette(['a' => $this->dropping('Orders')])->getConfigJson(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertSame(['Products', 'Cache'], array_column($decoded['items'], 'label'));
    }
}
