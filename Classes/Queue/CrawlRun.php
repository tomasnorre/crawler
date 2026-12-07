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

use AOE\Crawler\Value\QueueEntry;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * One run of compiling the URLs of crawler configurations, fx. one call of crawler:buildQueue:
 * its options, and the URLs and queue entries it collects.
 *
 * @internal
 */
final class CrawlRun
{
    /**
     * The set id of the queue entries written in this run
     */
    public readonly int $setId;

    /**
     * The URLs already handled in this run, by a key of URL, user groups and processing instruction filter,
     * so they are not added again
     *
     * @var array<string, string>
     */
    private array $handledUrls = [];

    /**
     * @var array<string, string>
     */
    private array $downloadUrls = [];

    /**
     * @var list<string>
     */
    private array $urlList = [];

    /**
     * @var list<QueueEntry>
     */
    private array $queueEntries = [];

    /**
     * @param int $scheduledTime Unix time to schedule the crawling to
     * @param int $requestsPerMinute Number of requests per minute (creates the interleave between requests)
     * @param bool $submitUrls If set, the URLs are added to the queue
     * @param bool $collectDownloadUrls If set (and $submitUrls is not), the URLs are collected for download
     * @param bool $collectQueueEntriesOnly If set, queue entries are only collected and not stored in the database
     * @param list<string> $processingInstructions If not empty, only URLs of these processing instructions are used
     * @param array<array-key, string> $configurationSelection If not empty, only these configuration keys are used
     * @param int|null $setId The set id of the queue entries, a new one if null
     */
    public function __construct(
        public readonly int $scheduledTime,
        public readonly int $requestsPerMinute,
        public readonly bool $submitUrls = false,
        public readonly bool $collectDownloadUrls = false,
        public readonly bool $collectQueueEntriesOnly = false,
        public readonly array $processingInstructions = [],
        public readonly array $configurationSelection = [],
        ?int $setId = null,
    ) {
        $this->setId = $setId ?? GeneralUtility::md5int(microtime());
    }

    /**
     * The configurations of the configuration selection, or all of them without a selection
     *
     * @param array<array-key, array<string, mixed>> $configurations The configurations by their name
     * @return array<array-key, array<string, mixed>>
     */
    public function getSelectedConfigurations(array $configurations): array
    {
        if ($this->configurationSelection === []) {
            return $configurations;
        }
        return array_filter(
            $configurations,
            // PHP turns numeric configuration names into int array keys, the selection holds strings
            fn (int|string $name): bool => in_array((string) $name, $this->configurationSelection, true),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * True without a selection of processing instructions, or if one of the selected processing instructions is
     * in the processing instruction filter of a configuration
     *
     * @param string $processingInstructionFilter Comma separated processing instructions, fx. "tx_indexedsearch_reindex"
     */
    public function isProcessingInstructionFilterSelected(string $processingInstructionFilter): bool
    {
        if ($this->processingInstructions === []) {
            return true;
        }
        $filteredProcessingInstructions = GeneralUtility::trimExplode(',', $processingInstructionFilter);
        return array_intersect($this->processingInstructions, $filteredProcessingInstructions) !== [];
    }

    public function isUrlHandled(string $url, string $userGroups = '', string $processingInstructionFilter = ''): bool
    {
        return isset($this->handledUrls[$this->getUrlKey($url, $userGroups, $processingInstructionFilter)]);
    }

    public function markUrlHandled(string $url, string $userGroups = '', string $processingInstructionFilter = ''): void
    {
        $this->handledUrls[$this->getUrlKey($url, $userGroups, $processingInstructionFilter)] = $url;
    }

    /**
     * The number of different URLs handled in this run
     */
    public function countHandledUrls(): int
    {
        return count($this->handledUrls);
    }

    /**
     * The time the next URL is scheduled to, full minutes after $scheduledTime:
     * every URL handled before adds 60 / $requestsPerMinute seconds.
     */
    public function getScheduledTimeOfNextUrl(): int
    {
        $scheduledTime = $this->scheduledTime + round($this->countHandledUrls() * (60 / $this->requestsPerMinute));
        return intval($scheduledTime / 60) * 60;
    }

    public function addDownloadUrl(string $url): void
    {
        $this->downloadUrls[$url] = $url;
    }

    /**
     * @return array<string, string>
     */
    public function getDownloadUrls(): array
    {
        return $this->downloadUrls;
    }

    /**
     * @param string $entry A URL with its scheduled time, fx. "[14-11-26 12:00] https://example.com/"
     */
    public function addUrlListEntry(string $entry): void
    {
        $this->urlList[] = $entry;
    }

    /**
     * @return list<string>
     */
    public function getUrlList(): array
    {
        return $this->urlList;
    }

    public function addQueueEntry(QueueEntry $queueEntry): void
    {
        $this->queueEntries[] = $queueEntry;
    }

    /**
     * The queue entries collected when $collectQueueEntriesOnly is set
     *
     * @return list<QueueEntry>
     */
    public function getQueueEntries(): array
    {
        return $this->queueEntries;
    }

    private function getUrlKey(string $url, string $userGroups, string $processingInstructionFilter): string
    {
        return json_encode([$url, $userGroups, $processingInstructionFilter], JSON_THROW_ON_ERROR);
    }
}
