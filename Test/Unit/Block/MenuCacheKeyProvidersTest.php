<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Block;

use Nebula\Core\Api\V1\MenuCacheKeyPartProviderInterface;
use Magento\Backend\Model\Menu;
use Magento\Backend\Model\Menu\Config as MenuConfig;
use Nebula\Core\Api\V1\MenuPositionResolverInterface;
use Magento\Framework\App\ObjectManager as AppObjectManager;
use Magento\Framework\App\Route\ConfigInterface as RouteConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Locale\ResolverInterface as LocaleResolverInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as UnitObjectManagerHelper;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Block\Menu as NebulaMenuBlock;
use Nebula\Component\Test\Unit\Double\AdminAuthSession;

/**
 * The sidebar is cached for a day, so a module that adds key parts through `cacheKeyProviders` has to
 * see them in the key, in a stable order, without a plugin.
 */
class MenuCacheKeyProvidersTest extends TestCase
{
    public function testWithoutProvidersTheKeyIsTheBlocksOwn(): void
    {
        $this->assertSame($this->block()->getCacheKeyInfo(), $this->block([])->getCacheKeyInfo());
    }

    public function testProvidedPartsAreAppendedAfterTheOwnParts(): void
    {
        $own = $this->block()->getCacheKeyInfo();

        $key = $this->block(['counts' => $this->provider('7')])->getCacheKeyInfo();

        $this->assertSame(array_merge($own, ['counts:7']), $key);
    }

    public function testPartsFollowTheArgumentNameNotTheLoadOrder(): void
    {
        $own = $this->block()->getCacheKeyInfo();

        $key = $this->block(['b' => $this->provider('2'), 'a' => $this->provider('1')])->getCacheKeyInfo();

        $this->assertSame(array_merge($own, ['a:1', 'b:2']), $key);
    }

    public function testAnEmptyPartAndANonProviderAddNothing(): void
    {
        $own = $this->block()->getCacheKeyInfo();

        $key = $this->block(['empty' => $this->provider(''), 'other' => new \stdClass()])->getCacheKeyInfo();

        $this->assertSame($own, $key);
    }

    public function testAChangedPartChangesTheKey(): void
    {
        $first = $this->block(['counts' => $this->provider('7')])->getCacheKeyInfo();
        $second = $this->block(['counts' => $this->provider('8')])->getCacheKeyInfo();

        $this->assertNotSame($first, $second);
    }

    private function provider(string $part): MenuCacheKeyPartProviderInterface
    {
        $provider = $this->createStub(MenuCacheKeyPartProviderInterface::class);
        $provider->method('getCacheKeyPart')->willReturn($part);

        return $provider;
    }

    /**
     * Two of core's backend block constructors reach for the global object manager when an optional
     * dependency is absent (`Backend\Block\Template` for the JSON and directory helpers, and
     * `Backend\Block\Menu` for the route config). A unit test has no application, so the instance is
     * set to a stub that hands back mocks and cleared again in tearDown. Nothing under test reads
     * any of them.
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
        // setInstance() will not take null, and leaving a stub behind would hand the next test in
        // the process an object manager that answers everything with a mock.
        $instance = new \ReflectionProperty(AppObjectManager::class, '_instance');
        $instance->setValue(null, null);
    }

    private function block(array $cacheKeyProviders = []): NebulaMenuBlock
    {
        $helper = new UnitObjectManagerHelper($this);

        $positionResolver = $this->createStub(MenuPositionResolverInterface::class);
        $positionResolver->method('getPosition')->willReturn('sidebar');

        // Core declares getUser() only in a docblock, so the double is what makes it mockable.
        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn(1);
        $authSession = $this->createStub(AdminAuthSession::class);
        $authSession->method('getUser')->willReturn($user);

        $locale = $this->createStub(LocaleResolverInterface::class);
        $locale->method('getLocale')->willReturn('en_US');

        $menuConfig = $this->createStub(MenuConfig::class);
        $menuConfig->method('getMenu')->willReturn($this->createStub(Menu::class));

        // An empty path is what makes the menu walk unreachable: the active-item resolver gives up
        // before it iterates, so the menu itself never has to be populated here.
        $request = $this->createStub(HttpRequest::class);
        $request->method('getOriginalPathInfo')->willReturn('');

        $context = $helper->getObject(
            \Magento\Backend\Block\Template\Context::class,
            ['request' => $request]
        );

        return $helper->getObject(NebulaMenuBlock::class, [
            'routeConfig' => $this->createStub(RouteConfigInterface::class),
            'context' => $context,
            'authSession' => $authSession,
            'menuConfig' => $menuConfig,
            'localeResolver' => $locale,
            'positionResolver' => $positionResolver,
            'cacheKeyProviders' => $cacheKeyProviders,
        ]);
    }
}
