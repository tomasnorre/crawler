<?php

declare(strict_types=1);

namespace MyVendor\MyExtension\EventListener;

use AOE\Crawler\Event\ModifyCrawlerConfigurationsEvent;
use AOE\Crawler\Value\CrawlerConfiguration;
use TYPO3\CMS\Core\Attribute\AsEventListener;

#[AsEventListener(identifier: 'my-extension/add-campaign-urls')]
final class AddCampaignUrlsListener
{
    public function __invoke(ModifyCrawlerConfigurationsEvent $event): void
    {
        $configurations = $event->getConfigurations();
        $default = $configurations['default'] ?? null;
        if ($default === null) {
            return;
        }

        // Also crawls the URLs of the configuration "default" with "&campaign=winter"
        $queryStrings = $default->queryStrings;
        foreach ($default->queryStrings as $queryString) {
            $queryStrings[] = $queryString . '&campaign=winter';
        }
        $configurations['default'] = new CrawlerConfiguration(
            settings: $default->settings,
            parameters: $default->parameters,
            expandedParameters: $default->expandedParameters,
            queryStrings: $queryStrings,
            origin: $default->origin,
        );
        $event->setConfigurations($configurations);
    }
}
