<?php

declare(strict_types=1);

namespace MyVendor\MyExtension\EventListener;

use AOE\Crawler\Event\ModifySkipPageEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

#[AsEventListener(identifier: 'my-extension/skip-doktype')]
final class SkipDoktypeListener
{
    private const SKIPPED_DOKTYPE = 116;

    public function __invoke(ModifySkipPageEvent $event): void
    {
        if ((int) $event->getPageRow()['doktype'] === self::SKIPPED_DOKTYPE) {
            $event->setSkipped('Doktype "' . self::SKIPPED_DOKTYPE . '" is not crawled');
        }
    }
}
