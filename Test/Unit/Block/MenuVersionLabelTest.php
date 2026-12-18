<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Block;

use Composer\InstalledVersions;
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
 * The sidebar footer's version line comes from Composer, and a shop where Composer does not know
 * the package must show no line at all rather than a bare "Nebula".
 */
class MenuVersionLabelTest extends TestCase
{
    private const PACKAGE = 'nebula/admin';

    /** @var array<string, mixed> */
    private array $composerData;

    /** @var callable Puts Composer's registered vendor lookup back. */
    private $restoreVendorLookup;

    public function testAReleaseReadsAsAVersion(): void
    {
        $this->install('1.3.0');

        $this->assertSame('Nebula v1.3.0', $this->block()->getNebulaVersionLabel());
    }

    public function testADevBranchIsShownAsIs(): void
    {
        $this->install('dev-main');

        $this->assertSame('Nebula dev-main', $this->block()->getNebulaVersionLabel());
    }

    public function testAMissingPackageGivesAnEmptyLabel(): void
    {
        InstalledVersions::reload(['root' => $this->composerData['root'], 'versions' => []]);

        $this->assertSame('', $this->block()->getNebulaVersionLabel());
    }

    private function install(string $prettyVersion): void
    {
        InstalledVersions::reload([
            'root' => $this->composerData['root'],
            'versions' => [self::PACKAGE => [
                'pretty_version' => $prettyVersion,
                'version' => $prettyVersion,
                'reference' => null,
                'type' => 'metapackage',
                'install_path' => null,
                'aliases' => [],
                'dev_requirement' => false,
            ]],
        ]);
    }

    /**
     * Makes `reload()` the only source Composer answers from: it lists every registered
     * autoloader's installed.php first, so on a real install the injected data is shadowed.
     *
     * @return callable Restores the previous lookup.
     */
    private function disableRegisteredVendorLookup(): callable
    {
        $class = new \ReflectionClass(InstalledVersions::class);
        $canGetVendors = $class->getProperty('canGetVendors');
        $byVendor = $class->getProperty('installedByVendor');
        $previous = [$canGetVendors->getValue(), $byVendor->getValue()];
        $canGetVendors->setValue(null, false);

        return static function () use ($canGetVendors, $byVendor, $previous): void {
            $canGetVendors->setValue(null, $previous[0]);
            $byVendor->setValue(null, $previous[1]);
        };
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
        $this->composerData = InstalledVersions::getRawData();
        $this->restoreVendorLookup = $this->disableRegisteredVendorLookup();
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
        InstalledVersions::reload($this->composerData);
        ($this->restoreVendorLookup)();
    }

    private function block(): NebulaMenuBlock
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
        ]);
    }
}
