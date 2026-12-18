<?php

declare(strict_types=1);

namespace Nebula\Core\Api\V1;

/**
 * What a Morning Brief block is asked about: which store views, and which period
 * against which comparison period. Boundaries are already converted to UTC from the
 * admin's timezone, so a provider can compare them to stored timestamps directly.
 */
interface BriefScopeInterface
{
    /**
     * @return int[] store view ids in scope, never empty
     */
    public function getStoreIds(): array;

    /**
     * @return int length of the period in days (7 or 30)
     */
    public function getPeriodDays(): int;

    /**
     * @return \DateTimeImmutable start of the period (inclusive, UTC)
     */
    public function getPeriodStart(): \DateTimeImmutable;

    /**
     * @return \DateTimeImmutable end of the period (exclusive, UTC)
     */
    public function getPeriodEnd(): \DateTimeImmutable;

    /**
     * @return \DateTimeImmutable start of the comparison period (inclusive, UTC)
     */
    public function getPreviousStart(): \DateTimeImmutable;

    /**
     * @return \DateTimeImmutable end of the comparison period (exclusive, UTC)
     */
    public function getPreviousEnd(): \DateTimeImmutable;
}
