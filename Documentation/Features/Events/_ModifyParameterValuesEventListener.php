<?php

declare(strict_types=1);

namespace MyVendor\MyExtension\EventListener;

use AOE\Crawler\Event\ModifyParameterValuesEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

#[AsEventListener(identifier: 'my-extension/expand-product-placeholder')]
final class ExpandProductPlaceholderListener
{
    public function __invoke(ModifyParameterValuesEvent $event): void
    {
        // Expands "&tx_shop[product]=[_PRODUCTS]" to one URL for each product
        if ($event->getPart() !== '_PRODUCTS') {
            return;
        }

        $event->setValues($this->getProductIds($event->getPageUid()));
    }

    /**
     * @return list<int>
     */
    private function getProductIds(int $pageUid): array
    {
        // Your own logic, fx. a query to your product table
        return [1, 2, 3];
    }
}
