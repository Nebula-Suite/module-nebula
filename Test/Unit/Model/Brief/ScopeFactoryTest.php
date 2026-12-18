<?php

declare(strict_types=1);

namespace Nebula\Core\Test\Unit\Model\Brief;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Core\Model\Brief\ScopeFactory;
use PHPUnit\Framework\TestCase;

class ScopeFactoryTest extends TestCase
{
    /**
     * @param string $zone
     * @param int[] $storeIds
     * @return ScopeFactory
     */
    private function factory(string $zone, array $storeIds = [1, 2]): ScopeFactory
    {
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('getConfigTimezone')->willReturn($zone);
        $stores = array_map(function (int $id): StoreInterface {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn($id);
            return $store;
        }, $storeIds);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn($stores);

        return new ScopeFactory($timezone, $storeManager);
    }

    public function testPeriodEndsAtLocalMidnightInUtc(): void
    {
        $now = new \DateTimeImmutable('2026-12-17 06:30:00', new \DateTimeZone('UTC'));
        $scope = $this->factory('Europe/Amsterdam')->create(0, 7, $now);

        self::assertSame('2026-12-16 23:00:00', $scope->getPeriodEnd()->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-09 23:00:00', $scope->getPeriodStart()->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-02 23:00:00', $scope->getPreviousStart()->format('Y-m-d H:i:s'));
        self::assertEquals($scope->getPeriodStart(), $scope->getPreviousEnd());
        self::assertSame('UTC', $scope->getPeriodEnd()->getTimezone()->getName());
    }

    public function testLocalDateDecidesTodayNotUtcDate(): void
    {
        $now = new \DateTimeImmutable('2026-12-17 23:30:00', new \DateTimeZone('UTC'));
        $scope = $this->factory('Europe/Amsterdam')->create(0, 7, $now);

        self::assertSame('2026-12-17 23:00:00', $scope->getPeriodEnd()->format('Y-m-d H:i:s'));
    }

    public function testUnknownPeriodFallsBackToSevenDays(): void
    {
        self::assertSame(7, $this->factory('UTC')->create(0, 12)->getPeriodDays());
        self::assertSame(30, $this->factory('UTC')->create(0, 30)->getPeriodDays());
    }

    public function testStoreFilter(): void
    {
        $factory = $this->factory('UTC');

        self::assertSame([1, 2], $factory->create(0)->getStoreIds());
        self::assertSame([2], $factory->create(2)->getStoreIds());
        self::assertSame([1, 2], $factory->create(99)->getStoreIds());
    }
}
