<?php

declare(strict_types=1);

namespace Nebula\Core\Api\V1;

/**
 * Decides where the admin menu is shown for the current request.
 *
 * The body class, the layout handle, the page layout swap and the menu template all read this one
 * answer. The default implementation returns the `nebula/theme/menu_position` setting; a module
 * that offers its own presentation to some users binds a preference for this interface. A position
 * other than the three core ones needs a layout handle `nebula_menu_<position>` and an entry in the
 * Menu block's `positionTemplates` argument, otherwise the block renders the sidebar template.
 */
interface MenuPositionResolverInterface
{
    /**
     * @return string A `Nebula\Core\Model\Config\Source\MenuPosition` value or a module's own position.
     */
    public function getPosition(): string;
}
