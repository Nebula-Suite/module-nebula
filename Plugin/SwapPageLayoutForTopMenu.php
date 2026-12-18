<?php

declare(strict_types=1);

namespace Nebula\Core\Plugin;

use Magento\Framework\View\Model\Layout\Merge;
use Nebula\Core\Api\V1\MenuPositionResolverInterface;
use Nebula\Core\Model\Config\Source\MenuPosition;

/**
 * Swaps page layouts to their top-menu equivalents when menu_position = "top".
 */
class SwapPageLayoutForTopMenu
{
    private const LAYOUT_MAP = [
        'admin-1column' => 'admin-1column-top',
        'admin-2columns-left' => 'admin-2columns-left-top',
    ];

    public function __construct(
        private readonly MenuPositionResolverInterface $positionResolver,
    ) {
    }

    public function afterGetPageLayout(Merge $subject, ?string $result): ?string
    {
        if ($result === null) {
            return $result;
        }

        if ($this->positionResolver->getPosition() !== MenuPosition::TOP) {
            return $result;
        }

        return self::LAYOUT_MAP[$result] ?? $result;
    }
}
