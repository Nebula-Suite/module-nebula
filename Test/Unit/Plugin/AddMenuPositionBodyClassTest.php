<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Plugin;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Result\Page as ResultPage;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Nebula\Core\Model\Menu\ConfigMenuPositionResolver;
use Nebula\Core\Plugin\AddMenuPositionBodyClass;

/**
 * The menu position has to reach the body as a CLASS, which is the half that was missing.
 *
 * The plugin used to append its token to the renderer's finished attribute string, so the page
 * carried `nebula-menu-top=""` and no `nebula-menu-top` class, and `body.nebula-menu-top` matched
 * nothing for as long as it had existed (#277). These assertions are about which of the two page
 * config calls happens, because that is the whole difference between a rule applying and a rule
 * being decoration.
 */
final class AddMenuPositionBodyClassTest extends TestCase
{
    /** @var PageConfig&MockObject */
    private PageConfig $pageConfig;

    protected function setUp(): void
    {
        $this->pageConfig = $this->createMock(PageConfig::class);
    }

    private function mark(?string $configured): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->with('nebula/theme/menu_position')->willReturn($configured);

        $page = $this->createMock(ResultPage::class);
        $page->method('getConfig')->willReturn($this->pageConfig);

        (new AddMenuPositionBodyClass(new ConfigMenuPositionResolver($scopeConfig)))
            ->beforeRenderResult($page, $this->createMock(ResponseInterface::class));
    }

    public function testTheConfiguredPositionReachesTheBodyAsAClass(): void
    {
        $this->pageConfig->expects(self::once())->method('addBodyClass')->with('nebula-menu-top');

        $this->mark('top');
    }

    /**
     * The bare attribute is kept on purpose: it is the one marker that is not also a styling hook,
     * so a browser check can read the menu position without depending on a class CSS may move.
     */
    public function testTheBareAttributeIsStillEmittedBesideTheClass(): void
    {
        $this->pageConfig->expects(self::once())
            ->method('setElementAttribute')
            ->with(PageConfig::ELEMENT_TYPE_BODY, 'nebula-menu-top', '');

        $this->mark('top');
    }

    public function testAnUnsetPositionFallsBackToTheSidebar(): void
    {
        // Not a cosmetic default: with no stored row the admin renders the sidebar, so a body that
        // claimed nothing would leave the sidebar rules unanchored on a fresh install.
        $this->pageConfig->expects(self::once())->method('addBodyClass')->with('nebula-menu-sidebar');

        $this->mark(null);
    }
}
