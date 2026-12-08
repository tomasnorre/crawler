<?php

declare(strict_types=1);

namespace MyVendor\MyExtension\EventListener;

use AOE\Crawler\Event\AfterQueueItemAddedEvent;

final class AfterQueueItemAddedEventListener
{
    public function __invoke(AfterQueueItemAddedEvent $afterQueueItemAddedEvent): void
    {
        $crawlResult = $afterQueueItemAddedEvent->getCrawlResult();
        if ($crawlResult->getErrorLog() !== []) {
            // Implement your wanted logic, fx. report the errors of the queue entry
            // $afterQueueItemAddedEvent->getQueueId()
        }
    }
}
