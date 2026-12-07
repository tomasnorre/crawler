<?php

declare(strict_types=1);

namespace AOE\Crawler\Domain\Repository;

/*
 * (c) 2021 Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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
use AOE\Crawler\Value\CrawlResult;
use AOE\Crawler\Value\QueueEntry;
use AOE\Crawler\Value\QueueFilter;
use Doctrine\DBAL\Exception;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/**
 * @internal since v9.2.5
 */
class QueueRepository implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    final public const TABLE_NAME = 'tx_crawler_queue';

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly ExtensionConfigurationProvider $extensionConfigurationProvider
    ) {
    }

    /**
     * Inserts the queue entry and returns its uid (qid). The qid of the entry itself is not used.
     */
    public function add(QueueEntry $queueEntry): int
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE_NAME);
        $connection->insert(self::TABLE_NAME, $queueEntry->toFieldArray());
        return (int) $connection->lastInsertId();
    }

    /**
     * Marks the queue entry as crawled at the given time, so it is no longer pending.
     * The result is saved too, if given.
     */
    public function markAsCrawled(int $queueId, int $execTime, ?CrawlResult $result = null): void
    {
        $fields = [
            'exec_time' => $execTime,
        ];
        if ($result instanceof CrawlResult) {
            $fields['result_data'] = $result->toResultData();
        }
        $this->update($queueId, $fields);
    }

    /**
     * Changes any fields of the queue entry, fx. the fields of the AfterQueueItemAddedEvent
     *
     * @param array<string, mixed> $fieldArray
     */
    public function update(int $queueId, array $fieldArray): void
    {
        $this->connectionPool->getConnectionForTable(self::TABLE_NAME)
            ->update(self::TABLE_NAME, $fieldArray, [
                'qid' => $queueId,
            ]);
    }

    public function findQueueEntry(int $queueId): ?QueueEntry
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);

        $row = $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('qid', $queryBuilder->createNamedParameter($queueId, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchAssociative();
        return is_array($row) ? QueueEntry::fromRow($row) : null;
    }

    /**
     * Returns the queue entry only if it is not crawled yet
     */
    public function findPendingQueueEntry(int $queueId): ?QueueEntry
    {
        $queueEntry = $this->findQueueEntry($queueId);
        if (!$queueEntry instanceof QueueEntry || $queueEntry->execTime !== 0) {
            return null;
        }
        return $queueEntry;
    }

    /**
     * Determines if a page is queued
     *
     * @param bool $pendingOnly Only entries that are not crawled yet
     * @param bool $scheduledOnly Only entries with a scheduled time
     * @param int $scheduledTime Only entries scheduled at this time, 0 for any time
     */
    public function isPageInQueue(
        int $pageUid,
        bool $pendingOnly = true,
        bool $scheduledOnly = false,
        int $scheduledTime = 0
    ): bool {
        $isPageInQueue = false;

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $statement = $queryBuilder
            ->from(self::TABLE_NAME)
            ->count('*')
            ->where(
                $queryBuilder->expr()->eq(
                    'page_id',
                    $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)
                )
            );

        if ($pendingOnly) {
            $statement->andWhere($queryBuilder->expr()->eq('exec_time', 0));
        }

        if ($scheduledOnly) {
            $statement->andWhere($queryBuilder->expr()->neq('scheduled', 0));
        }

        if ($scheduledTime) {
            $statement->andWhere(
                $queryBuilder->expr()->eq(
                    'scheduled',
                    $queryBuilder->createNamedParameter($scheduledTime, Connection::PARAM_INT)
                )
            );
        }

        // TODO: Currently it's not working if page doesn't exists. See tests
        $count = $statement
            ->executeQuery()
            ->fetchOne();

        if ($count !== false && $count > 0) {
            $isPageInQueue = true;
        }

        return $isPageInQueue;
    }

    /**
     * Cleans up entries that stayed for too long in the queue. These are default:
     * - processed entries that are over 1.5 days in age
     * - scheduled entries that are over 7 days old
     */
    public function cleanUpOldQueueEntries(): void
    {
        $extensionSettings = $this->extensionConfigurationProvider->getExtensionSettings();
        // 24*60*60 Seconds in 24 hours
        $processedAgeInSeconds = $extensionSettings->cleanUpProcessedAge * 86400;
        $scheduledAgeInSeconds = $extensionSettings->cleanUpScheduledAge * 86400;

        $now = time();
        $condition = '(exec_time<>0 AND exec_time<' . ($now - $processedAgeInSeconds) . ') OR scheduled<=' . ($now - $scheduledAgeInSeconds);

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $del = $queryBuilder
            ->delete(self::TABLE_NAME)
            ->where($condition)->executeStatement();

        if ($del === 0) {
            $this->logger?->info('No records was deleted.');
        }
    }

    /**
     * Whether the page has queue entries of the configuration that are not crawled yet. Without, adding URLs of the
     * configuration needs no check for duplicates.
     */
    public function hasPendingQueueEntriesForPage(int $pageUid, string $configurationHash): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);

        $count = $queryBuilder
            ->count('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('page_id', $pageUid),
                $queryBuilder->expr()->eq(
                    'configuration_hash',
                    $queryBuilder->createNamedParameter($configurationHash)
                ),
                $queryBuilder->expr()->eq('exec_time', 0)
            )
            ->executeQuery()
            ->fetchOne();

        return (int) $count > 0;
    }

    /**
     * Removes queue entries
     */
    public function flushQueue(QueueFilter $queueFilter): void
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);

        $this->addQueueFilterRestriction($queryBuilder, $queueFilter);

        $queryBuilder
            ->delete(self::TABLE_NAME)
            ->executeStatement();
    }

    /**
     * The queue ids of the entries that are not crawled yet and would crawl the same URL of the page at the same time
     *
     * @return list<int>
     */
    public function findPendingDuplicateQueueIds(
        bool $enableTimeslot,
        int $timestamp,
        int $currentTime,
        int $pageId,
        string $parametersHash
    ): array {
        $queueIds = [];

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $queryBuilder
            ->select('qid')
            ->from(self::TABLE_NAME);
        // if this entry is scheduled with "now"
        if ($timestamp <= $currentTime) {
            if ($enableTimeslot) {
                $timeBegin = $currentTime - 100;
                $timeEnd = $currentTime + 100;
                $queryBuilder
                    ->where('scheduled BETWEEN ' . $timeBegin . ' AND ' . $timeEnd . ' ')
                    ->orWhere($queryBuilder->expr()->lte('scheduled', $currentTime));
            } else {
                $queryBuilder
                    ->where($queryBuilder->expr()->lte('scheduled', $currentTime));
            }
        } else {
            // entry with a timestamp in the future need to have the same schedule time
            $queryBuilder
                ->where($queryBuilder->expr()->eq('scheduled', $timestamp));
        }

        $queryBuilder
            ->andWhere($queryBuilder->expr()->eq('exec_time', 0))
            ->andWhere(
                $queryBuilder->expr()->eq(
                    'page_id',
                    $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)
                )
            )
            ->andWhere(
                $queryBuilder->expr()->eq('parameters_hash', $queryBuilder->createNamedParameter(
                    $parametersHash,
                    Connection::PARAM_STR
                ))
            );

        $statement = $queryBuilder->executeQuery();

        while ($row = $statement->fetchAssociative()) {
            $queueIds[] = (int) $row['qid'];
        }

        return $queueIds;
    }

    /**
     * @return list<QueueEntry>
     */
    public function findQueueEntriesForPage(int $pageUid, int $itemsPerPage, QueueFilter $queueFilter): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter(
                    $pageUid,
                    Connection::PARAM_INT
                ))
            )
            ->orderBy('scheduled', 'DESC');

        $this->addQueueFilterRestriction($queryBuilder, $queueFilter);

        if ($itemsPerPage > 0) {
            $queryBuilder
                ->setMaxResults($itemsPerPage);
        }

        return array_map(QueueEntry::fromRow(...), $queryBuilder->executeQuery()->fetchAllAssociative());
    }

    /**
     * Restricts the query to the pending or finished queue entries, "all" adds no restriction
     */
    private function addQueueFilterRestriction(QueryBuilder $queryBuilder, QueueFilter $queueFilter): void
    {
        $restriction = match ((string) $queueFilter) {
            'pending' => $queryBuilder->expr()->eq('exec_time', 0),
            'finished' => $queryBuilder->expr()->gt('exec_time', 0),
            default => null,
        };
        if ($restriction !== null) {
            $queryBuilder->andWhere($restriction);
        }
    }

    /**
     * @return list<array<string, mixed>>
     * @throws Exception
     */
    public function findAll(): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME);
        return $queryBuilder->executeQuery()->fetchAllAssociative();
    }
}
