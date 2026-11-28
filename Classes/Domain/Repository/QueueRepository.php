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
use AOE\Crawler\Value\QueueEntry;
use AOE\Crawler\Value\QueueFilter;
use Doctrine\DBAL\Exception;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * @internal since v9.2.5
 */
class QueueRepository implements LoggerAwareInterface
{
    use LoggerAwareTrait;

    final public const TABLE_NAME = 'tx_crawler_queue';

    /**
     * Inserts a queue record and returns its uid (qid).
     *
     * @param array<string, mixed> $fieldArray
     */
    public function add(array $fieldArray): int
    {
        $connection = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable(self::TABLE_NAME);
        $connection->insert(self::TABLE_NAME, $fieldArray);
        return (int) $connection->lastInsertId();
    }

    /**
     * @param array<string, mixed> $fieldArray
     */
    public function update(int $queueId, array $fieldArray): void
    {
        GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable(self::TABLE_NAME)
            ->update(self::TABLE_NAME, $fieldArray, [
                'qid' => $queueId,
            ]);
    }

    /**
     * Returns the queue entry, if $force is false only if it has not been crawled yet.
     */
    public function getQueueEntriesByQid(int $queueId, bool $force): ?QueueEntry
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TABLE_NAME);

        $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('qid', $queryBuilder->createNamedParameter($queueId, Connection::PARAM_INT))
            );
        if (!$force) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('exec_time', 0));
        }
        $row = $queryBuilder->executeQuery()->fetchAssociative();
        return is_array($row) ? QueueEntry::fromRow($row) : null;
    }

    /**
     * Determines if a page is queued
     */
    public function isPageInQueue(
        int $uid,
        bool $unprocessed_only = true,
        bool $timed_only = false,
        int $timestamp = 0
    ): bool {
        $isPageInQueue = false;

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TABLE_NAME);
        $statement = $queryBuilder
            ->from(self::TABLE_NAME)
            ->count('*')
            ->where(
                $queryBuilder->expr()->eq(
                    'page_id',
                    $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)
                )
            );

        if ($unprocessed_only) {
            $statement->andWhere($queryBuilder->expr()->eq('exec_time', 0));
        }

        if ($timed_only) {
            $statement->andWhere($queryBuilder->expr()->neq('scheduled', 0));
        }

        if ($timestamp) {
            $statement->andWhere(
                $queryBuilder->expr()->eq(
                    'scheduled',
                    $queryBuilder->createNamedParameter($timestamp, Connection::PARAM_INT)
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
        $extensionSettings = GeneralUtility::makeInstance(
            ExtensionConfigurationProvider::class
        )->getExtensionSettings();
        // 24*60*60 Seconds in 24 hours
        $processedAgeInSeconds = $extensionSettings->cleanUpProcessedAge * 86400;
        $scheduledAgeInSeconds = $extensionSettings->cleanUpScheduledAge * 86400;

        $now = time();
        $condition = '(exec_time<>0 AND exec_time<' . ($now - $processedAgeInSeconds) . ') OR scheduled<=' . ($now - $scheduledAgeInSeconds);

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TABLE_NAME);
        $del = $queryBuilder
            ->delete(self::TABLE_NAME)
            ->where($condition)->executeStatement();

        if ($del === 0) {
            $this->logger?->info('No records was deleted.');
        }
    }

    /**
     * This method is used to count if there are ANY unprocessed queue entries
     * of a given page_id and the configuration which matches a given hash.
     * If there is none, we can skip an inner detail check
     */
    public function noUnprocessedQueueEntriesForPageWithConfigurationHashExist(
        int $uid,
        string $configurationHash
    ): bool {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TABLE_NAME);
        $noUnprocessedQueueEntriesFound = true;

        $result = $queryBuilder
            ->count('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('page_id', $uid),
                $queryBuilder->expr()->eq(
                    'configuration_hash',
                    $queryBuilder->createNamedParameter($configurationHash)
                ),
                $queryBuilder->expr()->eq('exec_time', 0)
            )
            ->executeQuery()
            ->fetchOne();

        if ($result) {
            $noUnprocessedQueueEntriesFound = false;
        }

        return $noUnprocessedQueueEntriesFound;
    }

    /**
     * Removes queue entries
     */
    public function flushQueue(QueueFilter $queueFilter): void
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TABLE_NAME);

        $this->addQueueFilterRestriction($queryBuilder, $queueFilter);

        $queryBuilder
            ->delete(self::TABLE_NAME)
            ->executeStatement();
    }

    /**
     * @return list<mixed> the qids of the duplicate queue entries
     */
    public function getDuplicateQueueItemsIfExists(
        bool $enableTimeslot,
        int $timestamp,
        int $currentTime,
        int $pageId,
        string $parametersHash
    ): array {
        $rows = [];

        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TABLE_NAME);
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
        } elseif ($timestamp > $currentTime) {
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
            $rows[] = $row['qid'];
        }

        return $rows;
    }

    /**
     * @return list<QueueEntry>
     */
    public function getQueueEntriesForPageId(int $id, int $itemsPerPage, QueueFilter $queueFilter): array
    {
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TABLE_NAME);
        $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('page_id', $queryBuilder->createNamedParameter(
                    $id,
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
        $queryBuilder = GeneralUtility::makeInstance(ConnectionPool::class)->getQueryBuilderForTable(self::TABLE_NAME);
        $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME);
        return $queryBuilder->executeQuery()->fetchAllAssociative();
    }
}
