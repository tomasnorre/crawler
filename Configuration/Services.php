<?php

declare(strict_types=1);

use AOE\Crawler\EventListener\EnableIndexingEventListener;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use TYPO3\CMS\IndexedSearch\Event\EnableIndexingEvent;

return static function (ContainerConfigurator $containerConfigurator): void {
    // EXT:indexed_search is optional, its event only exists if it is installed
    if (!class_exists(EnableIndexingEvent::class)) {
        return;
    }

    $containerConfigurator->services()
        ->set(EnableIndexingEventListener::class)
        ->tag('event.listener', [
            'identifier' => 'tx-crawler-enable-indexing',
        ]);
};
