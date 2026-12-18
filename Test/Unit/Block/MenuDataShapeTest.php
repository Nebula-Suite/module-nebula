<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Block;

use Magento\Backend\Model\Menu;
use Magento\Backend\Model\Menu\Config as MenuConfig;
use Magento\Backend\Model\Menu\Filter\IteratorFactory;
use Magento\Backend\Model\Menu\Item;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ObjectManager as AppObjectManager;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Route\ConfigInterface as RouteConfigInterface;
use Magento\Framework\Locale\ResolverInterface as LocaleResolverInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as UnitObjectManagerHelper;
use Magento\User\Model\User;
use Nebula\Component\Test\Unit\Double\AdminAuthSession;
use Nebula\Core\Api\V1\MenuBadgeProviderInterface;
use Nebula\Core\Block\Menu as NebulaMenuBlock;
use Nebula\Core\Model\Menu\MenuIconRegistry;
use Nebula\Menu\Model\PinnedItems;
use PHPUnit\Framework\TestCase;

/**
 * `getNebulaMenuData()` is public and after plugins remap it, so its array shape is part of the
 * `Api\V1` contract documented under "Menu data" in extension-points-surfaces.md. Renaming,
 * adding, dropping or retyping a key must fail here, and be a deliberate breaking change.
 */
class MenuDataShapeTest extends TestCase
{
    private const TOP_LEVEL_KEYS = ['items', 'activeParents', 'activeId', 'pinnedItems', 'pinnedIds', 'pinUrl'];

    private const NODE_KEYS = [
        'id', 'title', 'url', 'hasChildren', 'isActive', 'isActiveParent', 'badge', 'children',
    ];

    public function testTheTopLevelKeysAndTypesAreFixed(): void
    {
        $data = $this->data();

        $this->assertSame(self::TOP_LEVEL_KEYS, array_keys($data));
        $this->assertIsArray($data['items']);
        $this->assertTrue(array_is_list($data['items']));
        $this->assertIsArray($data['activeParents']);
        $this->assertIsString($data['activeId']);
        $this->assertIsArray($data['pinnedItems']);
        $this->assertTrue(array_is_list($data['pinnedItems']));
        $this->assertSame(['leaf'], $data['pinnedIds']);
        $this->assertIsString($data['pinUrl']);
    }

    public function testEveryNodeCarriesTheSameKeysAtEveryDepth(): void
    {
        $items = $this->data()['items'];

        $this->assertCount(1, $items);
        $section = $items[0];
        $this->assertNodeShape($section);
        $this->assertTrue($section['hasChildren']);
        $this->assertCount(1, $section['children']);

        $subsection = $section['children'][0];
        $this->assertNodeShape($subsection);
        $this->assertTrue($subsection['hasChildren']);
        $this->assertCount(1, $subsection['children']);

        $leaf = $subsection['children'][0];
        $this->assertNodeShape($leaf);
        $this->assertFalse($leaf['hasChildren']);
        $this->assertSame([], $leaf['children']);
    }

    public function testNodeValueTypes(): void
    {
        $leaf = $this->data()['items'][0]['children'][0]['children'][0];

        $this->assertSame('leaf', $leaf['id']);
        $this->assertSame('Leaf title', $leaf['title']);
        $this->assertSame('https://admin.test/leaf', $leaf['url']);
        $this->assertIsBool($leaf['hasChildren']);
        $this->assertIsBool($leaf['isActive']);
        $this->assertIsBool($leaf['isActiveParent']);
        $this->assertSame(3, $leaf['badge']);
    }

    public function testBadgeIsNullWithoutAProviderCount(): void
    {
        $this->assertNull($this->data()['items'][0]['badge']);
    }

    public function testPinnedItemsAreNodesOfTheSameShape(): void
    {
        $pinned = $this->data()['pinnedItems'];

        $this->assertCount(1, $pinned);
        $this->assertNodeShape($pinned[0]);
        $this->assertSame('leaf', $pinned[0]['id']);
    }

    /**
     * @param array<string, mixed> $node
     */
    private function assertNodeShape(array $node): void
    {
        $this->assertSame(self::NODE_KEYS, array_keys($node));
        $this->assertIsString($node['id']);
        $this->assertIsString($node['title']);
        $this->assertIsString($node['url']);
        $this->assertIsBool($node['hasChildren']);
        $this->assertIsBool($node['isActive']);
        $this->assertIsBool($node['isActiveParent']);
        $this->assertTrue($node['badge'] === null || is_int($node['badge']));
        $this->assertIsArray($node['children']);
        $this->assertTrue(array_is_list($node['children']));
    }

    /**
     * @return array<string, mixed>
     */
    private function data(): array
    {
        return $this->block()->getNebulaMenuData();
    }

    /**
     * A leaf under a subsection under a section, reached by the same iterator seam core uses, so the real tree builder
     * runs. Core's block constructors reach for the global object manager, hence the stub.
     */
    protected function setUp(): void
    {
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnCallback(
            fn (string $type): object => $this->createStub($type)
        );
        AppObjectManager::setInstance($objectManager);
    }

    protected function tearDown(): void
    {
        $instance = new \ReflectionProperty(AppObjectManager::class, '_instance');
        $instance->setValue(null, null);
    }

    private function item(string $id, string $title, string $url, array $children = []): Item
    {
        $item = $this->createStub(Item::class);
        $item->method('getId')->willReturn($id);
        $item->method('getTitle')->willReturn($title);
        $item->method('getUrl')->willReturn($url);
        $item->method('hasChildren')->willReturn($children !== []);
        $item->method('getChildren')->willReturn($children === [] ? null : $this->menuOf($children));

        return $item;
    }

    /**
     * @param list<Item> $items
     */
    private function menuOf(array $items): Menu
    {
        $menu = $this->createStub(Menu::class);
        $menu->method('getIterator')->willReturn(new \ArrayIterator($items));

        return $menu;
    }

    private function block(): NebulaMenuBlock
    {
        $helper = new UnitObjectManagerHelper($this);

        $leaf = $this->item('leaf', 'Leaf title', 'https://admin.test/leaf');
        $subsection = $this->item('subsection', 'Subsection', 'https://admin.test/subsection', [$leaf]);
        $section = $this->item('section', 'Section', 'https://admin.test/section', [$subsection]);
        $menu = $this->menuOf([$section]);
        $menu->method('getParentItems')->willReturn([]);
        $menu->method('get')->willReturn(null);

        $iteratorFactory = $this->createStub(IteratorFactory::class);
        $iteratorFactory->method('create')->willReturnCallback(
            static fn (array $args): \Iterator => $args['iterator']
        );

        $menuConfig = $this->createStub(MenuConfig::class);
        $menuConfig->method('getMenu')->willReturn($menu);

        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn(null);

        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(1);
        $authSession = $this->createStub(AdminAuthSession::class);
        $authSession->method('getUser')->willReturn($user);

        $locale = $this->createStub(LocaleResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');

        $request = $this->createStub(HttpRequest::class);
        $request->method('getOriginalPathInfo')->willReturn('');

        $urlBuilder = $this->createStub(\Magento\Backend\Model\UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturn('https://admin.test/nebula/menupin');

        $context = $helper->getObject(
            \Magento\Backend\Block\Template\Context::class,
            ['request' => $request, 'urlBuilder' => $urlBuilder]
        );

        $pinned = $this->createStub(PinnedItems::class);
        $pinned->method('getPinnedIds')->willReturn(['leaf']);

        $badges = $this->createStub(MenuBadgeProviderInterface::class);
        $badges->method('getBadges')->willReturn(['leaf' => 3]);

        return $helper->getObject(NebulaMenuBlock::class, [
            'routeConfig' => $this->createStub(RouteConfigInterface::class),
            'context' => $context,
            'authSession' => $authSession,
            'menuConfig' => $menuConfig,
            'iteratorFactory' => $iteratorFactory,
            'localeResolver' => $locale,
            'scopeConfig' => $scopeConfig,
            'pinnedItems' => $pinned,
            'iconRegistry' => $this->createStub(MenuIconRegistry::class),
            'badgeProviders' => [$badges],
        ]);
    }
}
