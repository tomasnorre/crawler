<?php

declare(strict_types=1);

namespace AOE\Crawler\EventListener;

use TYPO3\CMS\IndexedSearch\Event\EnableIndexingEvent;

/**
 * Enable indexing by EXT:indexed_search for crawler requests with
 * forceIndexing, even if "disableFrontendIndexing" is set.
 *
 * @psalm-api Event listener, registered in Configuration/Services.php
 *            only if EXT:indexed_search is installed
 */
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
