<?php

declare(strict_types=1);

namespace Nebula\Core\Api\V1;

/**
 * Supplies "needs attention" cards for the Nebula dashboard — actionable counts
 * the merchant should resolve (pending reviews, low stock, …). Generic: each
 * provider returns zero or more cards; the dashboard renders a card for each.
 * Bind providers into the Dashboard view model's `actionProviders` via di.xml.
 *
 * The dashboard does not check rights: it shows every card it gets to every admin
 * who may open it. A provider whose count or link needs a right injects
 * \Magento\Framework\AuthorizationInterface, asks for the resource that guards the
 * linked page, and returns [] before it counts when the admin lacks it.
 */
interface DashboardActionProviderInterface
{
    /**
     * @return array<int, array{label: string, count: int, url: string, description?: string}>
     *         Cards to show. Return [] (or count 0) when there is nothing to act on.
     */
    public function getActions(): array;
}
