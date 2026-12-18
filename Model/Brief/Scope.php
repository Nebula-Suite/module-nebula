<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Brief;

use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * Immutable Morning Brief scope. Build it through ScopeFactory, which applies the
 * admin's timezone.
 */
class Scope implements BriefScopeInterface
{
    /**
     * @param int[] $storeIds
     * @param int $periodDays
     * @param \DateTimeImmutable $periodStart
     * @param \DateTimeImmutable $periodEnd
     */
    public function __construct(
        private readonly array $storeIds,
        private readonly int $periodDays,
        private readonly \DateTimeImmutable $periodStart,
        private readonly \DateTimeImmutable $periodEnd
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getStoreIds(): array
    {
        return $this->storeIds;
    }

    /**
     * @inheritDoc
     */
    public function getPeriodDays(): int
    {
        return $this->periodDays;
    }

    /**
     * @inheritDoc
     */
    public function getPeriodStart(): \DateTimeImmutable
    {
        return $this->periodStart;
    }

    /**
     * @inheritDoc
     */
    public function getPeriodEnd(): \DateTimeImmutable
    {
        return $this->periodEnd;
    }

    /**
     * @inheritDoc
     */
    public function getPreviousStart(): \DateTimeImmutable
    {
        return $this->periodStart->modify(sprintf('-%d days', $this->periodDays));
    }

    /**
     * @inheritDoc
     */
    public function getPreviousEnd(): \DateTimeImmutable
    {
        return $this->periodStart;
    }
}
