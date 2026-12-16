<?php

declare(strict_types=1);

namespace AOE\Crawler\EventListener;

use TYPO3\CMS\IndexedSearch\Event\EnableIndexingEvent;

final class EnableIndexingEventListener
{
    public function __invoke(EnableIndexingEvent $event): void
    {
        $crawlerData = $event->getRequest()->getAttribute('tx_crawler');
        if (is_array($crawlerData) && ($crawlerData['forceIndexing'] ?? false)) {
            $event->enableIndexing();
        }
    }
}
