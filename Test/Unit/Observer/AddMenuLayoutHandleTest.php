<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Observer;

use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Model\Layout\Merge;
use Nebula\Core\Api\V1\MenuPositionResolverInterface;
use Nebula\Core\Observer\AddMenuLayoutHandle;
use PHPUnit\Framework\TestCase;

final class AddMenuLayoutHandleTest extends TestCase
{
    public function testTheHandleFollowsTheResolvedPosition(): void
    {
        $resolver = $this->createStub(MenuPositionResolverInterface::class);
        $resolver->method('getPosition')->willReturn('rail');

        $update = $this->createMock(Merge::class);
        $update->expects(self::once())->method('addHandle')->with('nebula_menu_rail');
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getUpdate')->willReturn($update);

        $event = new Event(['layout' => $layout]);
        (new AddMenuLayoutHandle($resolver))->execute(new Observer(['event' => $event]));
    }
}
