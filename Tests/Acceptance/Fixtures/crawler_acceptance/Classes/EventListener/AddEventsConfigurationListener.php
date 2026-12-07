<?php

declare(strict_types=1);

namespace AOE\CrawlerAcceptance\EventListener;

/*
 * (c) 2026 Tomas Norre Mikkelsen <tomasnorre@gmail.com>
 *
 * This file is part of the TYPO3 Crawler Extension.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use AOE\Crawler\Event\ModifyPageTSconfigEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Adds the crawler configuration "acceptanceEvents" to the page "Subpage Three" of the devbox
 */
#[AsEventListener(identifier: 'crawler-acceptance/add-events-configuration')]
final class AddEventsConfigurationListener
{
    private const PAGE_UID = 10;

    public function __invoke(ModifyPageTSconfigEvent $event): void
    {
        if ($event->getPageUid() !== self::PAGE_UID) {
            return;
        }

        $pageTSconfig = $event->getPageTSconfig();
        $pageTSconfig['tx_crawler.']['crawlerCfg.']['paramSets.']['acceptanceEvents'] =
            '&tx_acceptance=[_ACCEPTANCE_VALUES]';
        $pageTSconfig['tx_crawler.']['crawlerCfg.']['paramSets.']['acceptanceEvents.'] = [];
        $event->setPageTSconfig($pageTSconfig);
    }
}
