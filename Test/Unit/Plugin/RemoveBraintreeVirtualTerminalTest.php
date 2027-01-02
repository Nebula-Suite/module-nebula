<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Plugin;

use Magento\Backend\App\AbstractAction;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\Forward;
use Magento\Framework\Controller\Result\ForwardFactory;
use Nebula\Core\Api\V1\AdminThemeStateInterface;
use Nebula\Core\Plugin\RemoveBraintreeVirtualTerminal;
use PHPUnit\Framework\TestCase;

class RemoveBraintreeVirtualTerminalTest extends TestCase
{
    public function testAnswersNotFoundUnderNebula(): void
    {
        $forward = $this->createMock(Forward::class);
        $forward->expects($this->once())->method('forward')->with('noroute')->willReturnSelf();

        $result = $this->plugin(true, $forward)->aroundDispatch(
            $this->createMock(AbstractAction::class),
            fn () => $this->fail('The terminal must not run under Nebula.'),
            $this->createMock(RequestInterface::class)
        );

        $this->assertSame($forward, $result);
    }

    public function testLeavesTheTerminalAloneUnderALegacyTheme(): void
    {
        $forward = $this->createMock(Forward::class);
        $forward->expects($this->never())->method('forward');
        $request = $this->createMock(RequestInterface::class);
        $response = $this->createMock(ResponseInterface::class);

        $result = $this->plugin(false, $forward)->aroundDispatch(
            $this->createMock(AbstractAction::class),
            function (RequestInterface $passed) use ($request, $response): ResponseInterface {
                $this->assertSame($request, $passed);

                return $response;
            },
            $request
        );

        $this->assertSame($response, $result);
    }

    /**
     * @param bool $nebulaRendering
     * @param Forward $forward
     * @return RemoveBraintreeVirtualTerminal
     */
    private function plugin(bool $nebulaRendering, Forward $forward): RemoveBraintreeVirtualTerminal
    {
        $themeState = $this->createMock(AdminThemeStateInterface::class);
        $themeState->method('isNebulaRendering')->willReturn($nebulaRendering);
        $factory = $this->createMock(ForwardFactory::class);
        $factory->method('create')->willReturn($forward);

        return new RemoveBraintreeVirtualTerminal($themeState, $factory);
    }
}
