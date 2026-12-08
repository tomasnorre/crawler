<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Domain\Repository;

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
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Value\CrawlResult;
use AOE\Crawler\Value\QueueEntry;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Covers what the methods make of the query results, the queries themselves are covered by the functional test
 */
#[CoversClass(QueueRepository::class)]
final class QueueRepositoryTest extends UnitTestCase
{
    #[Test]
    public function findQueueEntryReturnsTheEntryOfTheRow(): void
    {
        $result = $this->createStub(Result::class);
        $result->method('fetchAssociative')->willReturn([
            'qid' => 12,
            'page_id' => 5,
            'exec_time' => 100,
        ]);

        $queueEntry = $this->createSubject($result)->findQueueEntry(12);

        self::assertSame(12, $queueEntry?->qid);
        self::assertSame(5, $queueEntry->pageId);
        self::assertSame(100, $queueEntry->execTime);
    }

    #[Test]
    public function findQueueEntryReturnsNullWithoutRow(): void
    {
        $result = $this->createStub(Result::class);
        $result->method('fetchAssociative')->willReturn(false);

        self::assertNull($this->createSubject($result)->findQueueEntry(12));
    }

    #[DataProvider('pendingQueueEntryDataProvider')]
    #[Test]
    public function findPendingQueueEntryReturnsOnlyEntriesThatAreNotCrawledYet(
        array|false $row,
        ?int $expectedQueueId
    ): void {
        $result = $this->createStub(Result::class);
        $result->method('fetchAssociative')->willReturn($row);

        self::assertSame($expectedQueueId, $this->createSubject($result)->findPendingQueueEntry(12)?->qid);
    }

    public static function pendingQueueEntryDataProvider(): iterable
    {
        yield 'Not crawled yet' => [[
            'qid' => 12,
            'exec_time' => 0,
        ], 12];
        yield 'Crawled' => [[
            'qid' => 12,
            'exec_time' => 1,
        ], null];
        yield 'No entry' => [false, null];
    }

    #[DataProvider('pendingQueueEntryCountDataProvider')]
    #[Test]
    public function hasPendingQueueEntriesForPageIsTrueForAtLeastOneEntry(mixed $count, bool $expected): void
    {
        $result = $this->createStub(Result::class);
        $result->method('fetchOne')->willReturn($count);

        self::assertSame($expected, $this->createSubject($result)->hasPendingQueueEntriesForPage(5, 'hash'));
    }

    #[Test]
    public function hasPendingQueueEntriesForPageCountsTheEntriesOfThePageThatAreNotCrawledYet(): void
    {
        $result = $this->createStub(Result::class);
        $result->method('fetchOne')->willReturn(0);

        $this->createSubject($result)->hasPendingQueueEntriesForPage(5, 'hash');

        self::assertSame([
            'count(*)',
            'from(tx_crawler_queue)',
            'where(page_id = 5, exec_time = 0)',
            'andWhere(configuration_hash = :hash)',
        ], $this->queryParts);
    }

    #[Test]
    public function hasPendingQueueEntriesForPageWithoutConfigurationHashCountsTheEntriesOfEveryConfiguration(): void
    {
        $result = $this->createStub(Result::class);
        $result->method('fetchOne')->willReturn(0);

        $this->createSubject($result)->hasPendingQueueEntriesForPage(5);

        self::assertSame([
            'count(*)',
            'from(tx_crawler_queue)',
            'where(page_id = 5, exec_time = 0)',
        ], $this->queryParts);
    }

    public static function pendingQueueEntryCountDataProvider(): iterable
    {
        yield 'No entry' => [0, false];
        yield 'One entry' => [1, true];
        yield 'Count as string, like some database drivers return it' => ['3', true];
        yield 'No result' => [false, false];
    }

    #[Test]
    public function findPendingDuplicateQueueIdsReturnsTheQueueIdsAsIntegers(): void
    {
        $result = $this->createStub(Result::class);
        $result->method('fetchAssociative')->willReturnOnConsecutiveCalls(
            [
                'qid' => '5',
            ],
            [
                'qid' => 7,
            ],
            false
        );

        self::assertSame([5, 7], $this->createSubject($result)->findPendingDuplicateQueueIds(false, 0, 10, 5, 'hash'));
    }

    /**
     * @param list<string> $expectedScheduledParts
     */
    #[DataProvider('pendingDuplicateQueryDataProvider')]
    #[Test]
    public function findPendingDuplicateQueueIdsLooksForEntriesScheduledAtTheSameTime(
        bool $enableTimeslot,
        int $timestamp,
        array $expectedScheduledParts
    ): void {
        $result = $this->createStub(Result::class);
        $result->method('fetchAssociative')->willReturn(false);

        $this->createSubject($result)->findPendingDuplicateQueueIds($enableTimeslot, $timestamp, 1000, 5, 'hash');

        self::assertSame([
            'select(qid)',
            'from(tx_crawler_queue)',
            ...$expectedScheduledParts,
            'andWhere(exec_time = 0)',
            'andWhere(page_id = :5)',
            'andWhere(parameters_hash = :hash)',
        ], $this->queryParts);
    }

    public static function pendingDuplicateQueryDataProvider(): iterable
    {
        yield 'Scheduled now, with time slot' => [
            'enableTimeslot' => true,
            'timestamp' => 1000,
            'expectedScheduledParts' => ['where(scheduled BETWEEN 900 AND 1100 )', 'orWhere(scheduled <= 1000)'],
        ];
        yield 'Scheduled now, without time slot' => [
            'enableTimeslot' => false,
            'timestamp' => 1000,
            'expectedScheduledParts' => ['where(scheduled <= 1000)'],
        ];
        yield 'Scheduled in the past' => [
            'enableTimeslot' => false,
            'timestamp' => 999,
            'expectedScheduledParts' => ['where(scheduled <= 1000)'],
        ];
        yield 'Scheduled in the future' => [
            'enableTimeslot' => true,
            'timestamp' => 1001,
            'expectedScheduledParts' => ['where(scheduled = 1001)'],
        ];
    }

    #[Test]
    public function addInsertsTheFieldsOfTheEntryAndReturnsTheNewQueueId(): void
    {
        $queueEntry = new QueueEntry(qid: 3, pageId: 5, parameters: '{"url":"https://example.com/"}');
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('insert')
            ->with('tx_crawler_queue', $queueEntry->toFieldArray());
        $connection->method('lastInsertId')->willReturn('17');

        self::assertSame(17, $this->createSubjectForConnection($connection)->add($queueEntry));
    }

    #[Test]
    public function markAsCrawledOnlySetsTheExecTimeWithoutResult(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('update')->with('tx_crawler_queue', [
            'exec_time' => 123,
        ], [
            'qid' => 12,
        ]);

        $this->createSubjectForConnection($connection)->markAsCrawled(12, 123);
    }

    #[Test]
    public function markAsCrawledSetsTheExecTimeAndTheResult(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('update')->with('tx_crawler_queue', [
            'exec_time' => 123,
            'result_data' => CrawlResult::error('Skipped')->toResultData(),
        ], [
            'qid' => 12,
        ]);

        $this->createSubjectForConnection($connection)->markAsCrawled(12, 123, CrawlResult::error('Skipped'));
    }

    #[Test]
    public function updateChangesTheGivenFieldsOfTheEntry(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('update')->with('tx_crawler_queue', [
            'result_data' => 'result',
            'added_by_listener' => 1,
        ], [
            'qid' => 12,
        ]);

        $this->createSubjectForConnection($connection)->update(12, [
            'result_data' => 'result',
            'added_by_listener' => 1,
        ]);
    }

    private function createSubjectForConnection(Connection $connection): QueueRepository
    {
        $connectionPool = $this->createStub(ConnectionPool::class);
        $connectionPool->method('getConnectionForTable')->willReturn($connection);

        return new QueueRepository($connectionPool, $this->createStub(ExtensionConfigurationProvider::class));
    }

    /**
     * The query parts the subject added to the query builder, fx. "where(exec_time = 0)"
     *
     * @var list<string>
     */
    private array $queryParts = [];

    private function createSubject(Result $result): QueueRepository
    {
        $expressionBuilder = $this->createStub(ExpressionBuilder::class);
        $expressionBuilder->method('eq')->willReturnCallback(
            static fn (string $fieldName, mixed $value): string => $fieldName . ' = ' . $value
        );
        $expressionBuilder->method('lte')->willReturnCallback(
            static fn (string $fieldName, mixed $value): string => $fieldName . ' <= ' . $value
        );

        $queryBuilder = $this->createStub(QueryBuilder::class);
        foreach (['select', 'count', 'from', 'where', 'andWhere', 'orWhere'] as $method) {
            $queryBuilder->method($method)->willReturnCallback(
                function (mixed ...$arguments) use ($method, $queryBuilder): QueryBuilder {
                    $givenArguments = array_filter($arguments, static fn (mixed $argument): bool => $argument !== null);
                    $this->queryParts[] = $method . '(' . implode(', ', $givenArguments) . ')';
                    return $queryBuilder;
                }
            );
        }
        $queryBuilder->method('expr')->willReturn($expressionBuilder);
        $queryBuilder->method('createNamedParameter')->willReturnCallback(
            static fn (mixed $value): string => ':' . $value
        );
        $queryBuilder->method('executeQuery')->willReturn($result);

        $connectionPool = $this->createStub(ConnectionPool::class);
        $connectionPool->method('getQueryBuilderForTable')->willReturn($queryBuilder);

        return new QueueRepository($connectionPool, $this->createStub(ExtensionConfigurationProvider::class));
    }
}
