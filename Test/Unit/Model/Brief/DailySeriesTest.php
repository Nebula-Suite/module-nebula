<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Brief;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\Core\Api\V1\BriefScopeInterface;
use Nebula\Core\Model\Brief\DailySeries;
use PHPUnit\Framework\TestCase;

class DailySeriesTest extends TestCase
{
    /**
     * @param string $zone
     * @return DailySeries
     */
    private function series(string $zone): DailySeries
    {
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn($zone);

        return new DailySeries($timezone);
    }

    /**
     * @return BriefScopeInterface three local Amsterdam days, 15 to 17 December, in UTC
     */
    private function scope(): BriefScopeInterface
    {
        $utc = new \DateTimeZone('UTC');
        $scope = $this->createStub(BriefScopeInterface::class);
        $scope->method('getPeriodStart')->willReturn(new \DateTimeImmutable('2026-12-14 23:00:00', $utc));
        $scope->method('getPeriodEnd')->willReturn(new \DateTimeImmutable('2026-12-17 23:00:00', $utc));
        $scope->method('getPeriodDays')->willReturn(3);

        return $scope;
    }

    public function testFillKeysDaysOnTheStoreClockAndZeroesGaps(): void
    {
        $filled = $this->series('Europe/Amsterdam')->fill(['2026-12-15' => '4', '2026-12-17' => 2.5], $this->scope());

        self::assertSame([4.0, 0.0, 2.5], $filled);
    }

    public function testFillIgnoresDaysOutsideThePeriod(): void
    {
        $filled = $this->series('Europe/Amsterdam')->fill(['2026-12-14' => 9, '2026-12-18' => 9], $this->scope());

        self::assertSame([0.0, 0.0, 0.0], $filled);
    }

    public function testDayExpressionShiftsByTheStoreOffset(): void
    {
        $expression = $this->series('Europe/Amsterdam')->dayExpression('o.created_at', $this->scope());

        self::assertSame('DATE(DATE_ADD(o.created_at, INTERVAL 3600 SECOND))', (string) $expression);
    }
}
