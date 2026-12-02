<?php

declare(strict_types=1);

namespace AOE\Crawler\Queue;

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
use AOE\Crawler\Configuration\ExtensionSettings;
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Event\AfterUrlAddedToQueueEvent;
use AOE\Crawler\Queue\Interface\QueueCallbackInterface;
use AOE\Crawler\Queue\Message\CrawlUrlMessage;
use AOE\Crawler\Service\PageUrlBuilder;
use AOE\Crawler\Sitemap\SitemapCallback;
use AOE\Crawler\Sitemap\SitemapUrlBuilder;
use AOE\Crawler\Value\CrawlerConfiguration;
use AOE\Crawler\Value\QueueEntry;
use AOE\Crawler\Value\QueueParameters;
use AOE\Crawler\Value\UrlListEntry;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Creates the URLs of crawler configurations, writes them to the queue (tx_crawler_queue)
 * and hands them over to the message bus.
 *
 * @internal
 */
final class QueueEntryWriter
{
    /**
     * The parameter of a queue entry holding the class name of its QueueCallbackInterface
     */
    public const CALLBACK_PARAMETER = QueueParameters::CALLBACK_PARAMETER;

    private readonly ExtensionSettings $extensionSettings;

    public function __construct(
        private readonly QueueRepository $queueRepository,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly PageUrlBuilder $pageUrlBuilder,
        private readonly CrawlUrlMessageDispatcher $crawlUrlMessageDispatcher,
        ExtensionConfigurationProvider $extensionConfigurationProvider,
        private readonly ClockInterface $clock,
        private readonly SitemapUrlBuilder $sitemapUrlBuilder,
    ) {
        $this->extensionSettings = $extensionConfigurationProvider->getExtensionSettings();
    }

    /**
     * Adds the URLs of a configuration to the run. Depending on the options of the run, they are added to the queue
     * or collected for download.
     *
     * @param array<string, mixed> $pageRow
     * @return list<UrlListEntry> The URLs, to list them in the backend module or on the command line
     */
    public function addUrlsOfConfiguration(CrawlerConfiguration $configuration, array $pageRow, CrawlRun $run): array
    {
        $processingInstructionFilter = $configuration->getProcessingInstructionFilter();
        if (!$run->isProcessingInstructionFilterSelected($processingInstructionFilter)) {
            return [];
        }
        $pageId = (int) $pageRow['uid'];
        $sitemapUrl = $configuration->getSitemapUrl();
        if ($sitemapUrl !== null) {
            return $this->addSitemapOfConfiguration($configuration, $sitemapUrl, $pageId, $run);
        }

        $urlListEntries = [];
        $skipInnerCheck = !$this->queueRepository->hasPendingQueueEntriesForPage($pageId, $configuration->getHash());
        $userGroups = $configuration->getUserGroups();

        foreach ($configuration->queryStrings as $queryString) {
            $url = $this->pageUrlBuilder->buildUrl(
                $pageId,
                $queryString,
                $configuration->getBaseUrl(),
                $configuration->getForceSsl()
            );

            if (!$url instanceof UriInterface) {
                continue;
            }

            $url = (string) $url;

            if ($run->isUrlHandled($url, $userGroups, $processingInstructionFilter)) {
                $urlListEntries[] = UrlListEntry::alreadyInRun($url);
            } else {
                $urlListEntries[] = $this->addUrlToRun($run, $pageId, $url, $configuration, $skipInnerCheck);
            }
            $run->markUrlHandled($url, $userGroups, $processingInstructionFilter);
        }

        return $urlListEntries;
    }

    /**
     * A sitemap configuration adds one queue entry, which reads the sitemap and adds its URLs to the queue
     * when it is processed, see SitemapCallback.
     *
     * @return list<UrlListEntry> The sitemap, or nothing if no sitemap URL can be built
     */
    private function addSitemapOfConfiguration(
        CrawlerConfiguration $configuration,
        string $sitemapUrl,
        int $pageId,
        CrawlRun $run
    ): array {
        $url = $this->sitemapUrlBuilder->buildUrl(
            $pageId,
            $sitemapUrl,
            $configuration->getBaseUrl(),
            $configuration->getForceSsl()
        );
        if (!$url instanceof UriInterface) {
            return [];
        }

        $url = (string) $url;
        if ($run->isUrlHandled($url)) {
            return [UrlListEntry::alreadyInRun($url)];
        }
        $scheduledTime = $run->getScheduledTimeOfNextUrl();
        $run->markUrlHandled($url);

        if ($run->mode->isCreatingQueueEntries()) {
            $this->addSitemapCallback($run, $pageId, $url, $configuration->getName());
        }
        return [UrlListEntry::sitemap($url, $scheduledTime)];
    }

    private function addSitemapCallback(CrawlRun $run, int $pageId, string $sitemapUrl, string $configurationName): void
    {
        $parameters = [
            SitemapCallback::PARAMETER_SITEMAP_URL => $sitemapUrl,
            SitemapCallback::PARAMETER_CONFIGURATION => $configurationName,
            SitemapCallback::PARAMETER_PAGE_ID => $pageId,
            SitemapCallback::PARAMETER_SET_ID => $run->setId,
        ];
        if ($run->mode === CrawlRunMode::CollectQueueEntries) {
            $run->addQueueEntry(new QueueEntry(
                pageId: $pageId,
                parameters: QueueParameters::forCallback(SitemapCallback::class, $parameters)->toJson(),
                scheduled: $run->scheduledTime,
                setId: $run->setId,
                configuration: $configurationName,
            ));
            return;
        }
        $this->addCallback(SitemapCallback::class, $parameters, $pageId, $run->scheduledTime, $run->setId);
    }

    /**
     * Adds the URL to the queue or collects it, depending on the mode of the run
     */
    private function addUrlToRun(
        CrawlRun $run,
        int $pageId,
        string $url,
        CrawlerConfiguration $configuration,
        bool $skipInnerCheck
    ): UrlListEntry {
        $scheduledTime = $run->getScheduledTimeOfNextUrl();

        if ($run->mode === CrawlRunMode::CollectDownloadUrls) {
            $run->addDownloadUrl($url);
        }

        if ($run->mode->isCreatingQueueEntries()) {
            $added = $this->addUrl($run, $pageId, $url, $configuration, $run->scheduledTime, $skipInnerCheck);
            // Collected queue entries are never stored, so addUrl() returns false for them as well
            if ($added === false && $run->mode === CrawlRunMode::AddToQueue) {
                return UrlListEntry::alreadyInQueue($url, $scheduledTime);
            }
        }
        return UrlListEntry::scheduled($url, $scheduledTime);
    }

    /**
     * Adds a URL to the queue, unless an equal entry is already queued. Returns whether it was added.
     * If the run only collects queue entries, the entry is added to the run instead and false is returned.
     *
     * @param int $scheduled Scheduled time
     * @param bool $skipInnerDuplicationCheck Skip the check for an equal entry
     * @param CrawlPriority|null $priority The priority to crawl the URL with, null for the priority of the page
     */
    public function addUrl(
        CrawlRun $run,
        int $pageId,
        string $url,
        CrawlerConfiguration $configuration,
        int $scheduled,
        bool $skipInnerDuplicationCheck = false,
        ?CrawlPriority $priority = null
    ): bool {
        $urlAdded = false;
        $duplicateQueueIds = [];

        $parameters = $this->createUrlParameters($url, $configuration)->toJson();
        $queueEntry = new QueueEntry(
            pageId: $pageId,
            parameters: $parameters,
            parametersHash: md5($parameters),
            configurationHash: $configuration->getHash(),
            scheduled: $scheduled,
            setId: $run->setId,
            configuration: $configuration->getName(),
        );

        if ($run->mode === CrawlRunMode::CollectQueueEntries) {
            // the entries will only be registered and not stored to the database
            $run->addQueueEntry($queueEntry);
        } else {
            if (!$skipInnerDuplicationCheck) {
                // check if there is already an equal entry
                $duplicateQueueIds = $this->queueRepository->findPendingDuplicateQueueIds(
                    $this->extensionSettings->enableTimeslot,
                    $scheduled,
                    $this->clock->now()->getTimestamp(),
                    $queueEntry->pageId,
                    $queueEntry->parametersHash
                );
            }
            if ($duplicateQueueIds === []) {
                $uid = $this->queueRepository->add($queueEntry);
                $urlAdded = true;

                $this->eventDispatcher->dispatch(
                    new AfterUrlAddedToQueueEvent((string) $uid, $queueEntry->toFieldArray())
                );
                $this->dispatchCrawlUrlMessage($uid, $pageId, $scheduled, $priority);
            }
        }

        return $urlAdded;
    }

    private function createUrlParameters(string $url, CrawlerConfiguration $configuration): QueueParameters
    {
        // fe user group simulation, "0" are no user groups
        $userGroups = implode(
            ',',
            array_unique(GeneralUtility::intExplode(',', $configuration->getUserGroups(), true))
        );
        return QueueParameters::forUrl(
            $url,
            $userGroups === '0' ? '' : $userGroups,
            GeneralUtility::trimExplode(',', $configuration->getProcessingInstructionFilter()),
            $configuration->getProcessingInstructionParameters(),
        );
    }

    /**
     * Adds a queue entry that calls a QueueCallbackInterface instead of crawling a URL. Returns the queue id.
     *
     * @param class-string<QueueCallbackInterface> $callbackClassName
     * @param array<array-key, mixed> $parameters Handed over to QueueCallbackInterface::execute(), must be JSON encodable
     * @param int $pageId The page the queue entry is shown with in the crawler log
     * @param int $scheduled When to execute the callback, 0 for now
     * @param int $setId The set the queue entry belongs to, fx. to filter the crawler log
     * @psalm-api Used by other extensions, see Documentation/Features/QueueCallbacks
     */
    public function addCallback(
        string $callbackClassName,
        array $parameters = [],
        int $pageId = 0,
        int $scheduled = 0,
        int $setId = 0
    ): int {
        $scheduled = $scheduled ?: $this->clock->now()->getTimestamp();

        $queueId = $this->queueRepository->add(new QueueEntry(
            pageId: $pageId,
            parameters: QueueParameters::forCallback($callbackClassName, $parameters)->toJson(),
            scheduled: $scheduled,
            setId: $setId,
        ));
        $this->dispatchCrawlUrlMessage($queueId, $pageId, $scheduled);

        return $queueId;
    }

    /**
     * Hands the queue record over to the message bus. Records scheduled in the future are delayed accordingly.
     */
    private function dispatchCrawlUrlMessage(
        int $queueId,
        int $pageId,
        int $scheduled,
        ?CrawlPriority $priority = null
    ): void {
        $this->crawlUrlMessageDispatcher->dispatch(
            new CrawlUrlMessage($queueId),
            $pageId,
            $scheduled - $this->clock->now()->getTimestamp(),
            $priority
        );
    }
}
