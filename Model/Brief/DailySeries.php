<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Brief;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * Cuts a Brief period into days on the store's clock: a SQL expression that buckets a
 * UTC timestamp column by local day, and a filler that turns the grouped result into one
 * value per day of the period.
 */
class DailySeries
{
    public function __construct(
        private readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * @param string $column UTC timestamp column, quoted or qualified as the query needs
     * @param BriefScopeInterface $scope
     * @return \Zend_Db_Expr local date of the column as Y-m-d
     */
    public function dayExpression(string $column, BriefScopeInterface $scope): \Zend_Db_Expr
    {
        // One offset for the whole period: a daylight saving switch moves at most an hour across midnight.
        $offset = $this->zone()->getOffset($scope->getPeriodEnd());

        return new \Zend_Db_Expr(sprintf('DATE(DATE_ADD(%s, INTERVAL %d SECOND))', $column, $offset));
    }

    /**
     * @param array<string, int|float|string> $byDay values keyed by local date Y-m-d
     * @param BriefScopeInterface $scope
     * @return float[] one entry per day of the period, oldest first, 0.0 for a missing day
     */
    public function fill(array $byDay, BriefScopeInterface $scope): array
    {
        $start = $scope->getPeriodStart()->setTimezone($this->zone());
        $series = [];
        for ($i = 0; $i < $scope->getPeriodDays(); $i++) {
            $series[] = (float) ($byDay[$start->modify(sprintf('+%d days', $i))->format('Y-m-d')] ?? 0);
        }

        return $series;
    }

    /**
     * @return \DateTimeZone
     */
    private function zone(): \DateTimeZone
    {
        return new \DateTimeZone($this->timezone->getConfigTimezone());
    }
}
