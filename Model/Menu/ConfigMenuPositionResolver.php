<?php

declare(strict_types=1);

namespace Nebula\Core\Model\Menu;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Nebula\Core\Api\V1\MenuPositionResolverInterface;
use Nebula\Core\Model\Config\Source\MenuPosition;
use Nebula\Core\Model\Config\Theme;

/**
 * The install-wide menu position from `nebula/theme/menu_position`, the sidebar when unset.
 */
class ConfigMenuPositionResolver implements MenuPositionResolverInterface
{
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
    ) {
    }

    public function getPosition(): string
    {
        return (string) ($this->scopeConfig->getValue(Theme::XML_PATH_MENU_POSITION) ?: MenuPosition::SIDEBAR);
    }
}
