<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Plugin;

use Magento\Framework\View\Model\Layout\Merge;
use Nebula\Core\Api\V1\MenuPositionResolverInterface;
use Nebula\Core\Plugin\SwapPageLayoutForTopMenu;
use PHPUnit\Framework\TestCase;

final class SwapPageLayoutForTopMenuTest extends TestCase
{
    private function swap(string $position, ?string $layout): ?string
    {
        $resolver = $this->createStub(MenuPositionResolverInterface::class);
        $resolver->method('getPosition')->willReturn($position);

        return (new SwapPageLayoutForTopMenu($resolver))
            ->afterGetPageLayout($this->createStub(Merge::class), $layout);
    }

    public function testTopSwapsTheKnownLayouts(): void
    {
        self::assertSame('admin-1column-top', $this->swap('top', 'admin-1column'));
        self::assertSame('admin-2columns-left-top', $this->swap('top', 'admin-2columns-left'));
    }

    public function testOtherPositionsAndUnknownLayoutsPassThrough(): void
    {
        self::assertSame('admin-1column', $this->swap('sidebar', 'admin-1column'));
        self::assertSame('admin-1column', $this->swap('magento', 'admin-1column'));
        self::assertSame('other', $this->swap('top', 'other'));
        self::assertNull($this->swap('top', null));
    }
}
