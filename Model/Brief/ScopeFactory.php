<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Brief;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\StoreManagerInterface;
use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * Builds the Brief scope: the last N whole days in the admin's timezone, ending at
 * the start of today, so the figures do not move while the admin reads them.
 */
class ScopeFactory
{
    public const PERIODS = [7, 30];

    public function __construct(
        private readonly TimezoneInterface $timezone,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * @param int $storeId 0 for every store view
     * @param int $periodDays falls back to 7 when not one of PERIODS
     * @param \DateTimeImmutable|null $now for tests; defaults to the current time
     * @return BriefScopeInterface
     */
    public function create(int $storeId = 0, int $periodDays = 7, ?\DateTimeImmutable $now = null): BriefScopeInterface
    {
        $periodDays = in_array($periodDays, self::PERIODS, true) ? $periodDays : self::PERIODS[0];
        $zone = new \DateTimeZone($this->timezone->getConfigTimezone());
        $utc = new \DateTimeZone('UTC');
        $today = ($now ?? new \DateTimeImmutable('now', $utc))->setTimezone($zone)->setTime(0, 0);
        $start = $today->modify(sprintf('-%d days', $periodDays));

        return new Scope(
            $this->resolveStoreIds($storeId),
            $periodDays,
            $start->setTimezone($utc),
            $today->setTimezone($utc)
        );
    }

    /**
     * @param int $storeId
     * @return int[]
     */
    private function resolveStoreIds(int $storeId): array
    {
        $ids = [];
        foreach ($this->storeManager->getStores() as $store) {
            $ids[] = (int) $store->getId();
        }
        if ($storeId > 0 && in_array($storeId, $ids, true)) {
            return [$storeId];
        }

        return $ids !== [] ? $ids : [1];
    }
}
