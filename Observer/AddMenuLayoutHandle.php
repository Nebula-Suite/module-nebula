<?php

declare(strict_types=1);

namespace Nebula\Core\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Nebula\Core\Api\V1\MenuPositionResolverInterface;

class AddMenuLayoutHandle implements ObserverInterface
{
    public function __construct(
        private readonly MenuPositionResolverInterface $positionResolver,
    ) {
    }

    public function execute(Observer $observer): void
    {
        $layout = $observer->getEvent()->getLayout();
        $layout->getUpdate()->addHandle('nebula_menu_' . $this->positionResolver->getPosition());
    }
}
