<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Menu;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Core\Model\Menu\ConfigMenuPositionResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConfigMenuPositionResolverTest extends TestCase
{
    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function positions(): array
    {
        return [
            'sidebar' => ['sidebar', 'sidebar'],
            'top' => ['top', 'top'],
            'magento' => ['magento', 'magento'],
            'unset falls back to the sidebar' => [null, 'sidebar'],
            'empty falls back to the sidebar' => ['', 'sidebar'],
        ];
    }

    #[DataProvider('positions')]
    public function testItReadsTheConfiguredPosition(mixed $stored, string $expected): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->with('nebula/theme/menu_position')->willReturn($stored);

        self::assertSame($expected, (new ConfigMenuPositionResolver($scopeConfig))->getPosition());
    }
}
