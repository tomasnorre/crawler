<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional;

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

use AOE\Crawler\Configuration\ExtensionConfigurationProvider;
use AOE\Crawler\Domain\Repository\ConfigurationRepository;
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Queue\CrawlUrlMessageDispatcher;
use AOE\Crawler\Queue\QueueEntryWriter;
use AOE\Crawler\Service\ConfigurationService;
use AOE\Crawler\Service\CrawlerConfigurationModifier;
use AOE\Crawler\Service\PageConfigurationResolver;
use AOE\Crawler\Service\PageSkipReasonResolver;
use AOE\Crawler\Service\PageTSconfigModifier;
use AOE\Crawler\Service\PageUrlBuilder;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use TYPO3\CMS\Core\Clock\SystemClock;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Creates the queue services with the real services of the functional test instance.
 */
trait QueueEntryWriterTestTrait
{
    private function createQueueEntryWriter(
        MessageBusInterface $messageBus,
        ?QueueRepository $queueRepository = null,
        ?ClockInterface $clock = null,
    ): QueueEntryWriter {
        return new QueueEntryWriter(
            $queueRepository ?? $this->get(QueueRepository::class),
            GeneralUtility::makeInstance(EventDispatcher::class),
            $this->get(PageUrlBuilder::class),
            new CrawlUrlMessageDispatcher($messageBus, $this->get(ConnectionPool::class)),
            $this->get(ExtensionConfigurationProvider::class),
            $clock ?? new SystemClock(),
        );
    }

    private function createPageConfigurationResolver(): PageConfigurationResolver
    {
        return new PageConfigurationResolver(
            $this->get(PageSkipReasonResolver::class),
            $this->get(ConfigurationService::class),
            new ConfigurationRepository(GeneralUtility::makeInstance(ConnectionPool::class)),
            new PageTSconfigModifier(GeneralUtility::makeInstance(EventDispatcher::class)),
            new CrawlerConfigurationModifier(GeneralUtility::makeInstance(EventDispatcher::class)),
        );
    }
}
