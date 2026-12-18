<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Brief;

use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Model\Order;
use Nebula\Core\Api\V1\BriefScopeInterface;

/**
 * Revenue and order count for the Brief headline, read live from sales_order rather
 * than the report aggregates, which only fill after a statistics refresh.
 */
class Headline
{
    /** Presets hide or show the headline under this id, like a block. */
    public const ID = 'headline';
    public const ACL_RESOURCE = 'Magento_Sales::sales_order';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly DailySeries $dailySeries
    ) {
    }

    /**
     * @param BriefScopeInterface $scope
     * @return array{revenue: float, orders: int, previous_revenue: float, previous_orders: int, daily: float[]}
     *         revenue in base currency, canceled orders excluded; daily is revenue per day of
     *         the period, oldest first, one entry per day
     */
    public function getFigures(BriefScopeInterface $scope): array
    {
        [$revenue, $orders] = $this->sum($scope, $scope->getPeriodStart(), $scope->getPeriodEnd());
        [$previousRevenue, $previousOrders] = $this->sum($scope, $scope->getPreviousStart(), $scope->getPreviousEnd());

        return [
            'revenue' => $revenue,
            'orders' => $orders,
            'previous_revenue' => $previousRevenue,
            'previous_orders' => $previousOrders,
            'daily' => $this->daily($scope),
        ];
    }

    /**
     * @param BriefScopeInterface $scope
     * @param \DateTimeImmutable $from
     * @param \DateTimeImmutable $to
     * @return array{0: float, 1: int}
     */
    private function sum(BriefScopeInterface $scope, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $connection = $this->resource->getConnection('sales');
        $select = $connection->select()
            ->from(
                $this->resource->getTableName('sales_order', 'sales'),
                ['revenue' => 'SUM(base_grand_total)', 'orders' => 'COUNT(*)']
            )
            ->where('created_at >= ?', $from->format('Y-m-d H:i:s'))
            ->where('created_at < ?', $to->format('Y-m-d H:i:s'))
            ->where('state <> ?', Order::STATE_CANCELED)
            ->where('store_id IN (?)', $scope->getStoreIds());
        $row = $connection->fetchRow($select) ?: [];

        return [(float) ($row['revenue'] ?? 0), (int) ($row['orders'] ?? 0)];
    }

    /**
     * Revenue per day of the period, days cut on the store's clock.
     *
     * @param BriefScopeInterface $scope
     * @return float[] one entry per day, oldest first, 0.0 for a day without orders
     */
    private function daily(BriefScopeInterface $scope): array
    {
        $connection = $this->resource->getConnection('sales');
        $select = $connection->select()
            ->from(
                $this->resource->getTableName('sales_order', 'sales'),
                ['day' => $this->dailySeries->dayExpression('created_at', $scope), 'revenue' => 'SUM(base_grand_total)']
            )
            ->where('created_at >= ?', $scope->getPeriodStart()->format('Y-m-d H:i:s'))
            ->where('created_at < ?', $scope->getPeriodEnd()->format('Y-m-d H:i:s'))
            ->where('state <> ?', Order::STATE_CANCELED)
            ->where('store_id IN (?)', $scope->getStoreIds())
            ->group('day');

        return $this->dailySeries->fill($connection->fetchPairs($select), $scope);
    }
}
