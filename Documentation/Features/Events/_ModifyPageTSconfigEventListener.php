<?php

declare(strict_types=1);

namespace MyVendor\MyExtension\EventListener;

use AOE\Crawler\Event\ModifyPageTSconfigEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

#[AsEventListener(identifier: 'my-extension/add-crawler-configuration')]
final class AddCrawlerConfigurationListener
{
    public function __invoke(ModifyPageTSconfigEvent $event): void
    {
        if ($event->getPageUid() !== 42) {
            return;
        }

        // Crawls page 42 in the languages 0 and 1
        $pageTSconfig = $event->getPageTSconfig();
        $pageTSconfig['tx_crawler.']['crawlerCfg.']['paramSets.']['languages'] = '&L=[0-1]';
        $pageTSconfig['tx_crawler.']['crawlerCfg.']['paramSets.']['languages.'] = [];
        $event->setPageTSconfig($pageTSconfig);
    }
}
