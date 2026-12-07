<?php

declare(strict_types=1);

namespace MyVendor\MyExtension\EventListener;

use AOE\Crawler\Event\InvokeQueueChangeEvent;
use AOE\Crawler\Event\QueueChangeReason;

final class InvokeQueueChangeEventListener
{
    public function __invoke(InvokeQueueChangeEvent $invokeQueueChangeEvent): void
    {
        if ($invokeQueueChangeEvent->getReason() === QueueChangeReason::BackendModule) {
            // URLs were added in the backend module, getReasonDetailedText() tells by whom
        }
    }
}
