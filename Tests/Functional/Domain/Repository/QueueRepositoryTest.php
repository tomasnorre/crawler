<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Domain\Repository;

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

use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Tests\Functional\BackendRequestTestTrait;
use AOE\Crawler\Value\CrawlResult;
use AOE\Crawler\Value\QueueEntry;
use AOE\Crawler\Value\QueueFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class QueueRepositoryTest extends FunctionalTestCase
{
    use BackendRequestTestTrait;

    protected array $coreExtensionsToLoad = ['info', 'seo'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    protected \AOE\Crawler\Domain\Repository\QueueRepository $subject;

    /**
     * Creates the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->setupBackendRequest();

        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/tx_crawler_queue.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/pages.csv');

        $this->subject = $this->get(QueueRepository::class);
    }

    #[Test]
    public function addInsertsRecordAndReturnsQueueId(): void
    {
        // The qid of the entry is not used, the database gives the record a new one
        $queueId = $this->subject->add(new QueueEntry(
            qid: 1004,
            pageId: 99,
            parameters: '{"url":"https://example.com/"}',
            configuration: 'FirstConfiguration',
        ));

        self::assertNotSame(1004, $queueId);
        $queueEntry = $this->subject->findPendingQueueEntry($queueId);
        self::assertSame($queueId, $queueEntry?->qid);
        self::assertSame(99, $queueEntry->pageId);
        self::assertSame('{"url":"https://example.com/"}', $queueEntry->parameters);
        self::assertSame('FirstConfiguration', $queueEntry->configuration);
    }

    #[Test]
    public function markAsCrawledSetsTheExecTimeAndKeepsTheResult(): void
    {
        $this->subject->update(1004, [
            'result_data' => 'result',
        ]);

        $this->subject->markAsCrawled(1004, 123);

        self::assertNull($this->subject->findPendingQueueEntry(1004));
        $queueEntry = $this->subject->findQueueEntry(1004);
        self::assertSame(123, $queueEntry?->execTime);
        self::assertSame('result', $queueEntry->resultData);
    }

    #[Test]
    public function markAsCrawledSavesTheResult(): void
    {
        $this->subject->markAsCrawled(1004, 123, CrawlResult::error('Skipped'));

        $queueEntry = $this->subject->findQueueEntry(1004);
        self::assertSame(123, $queueEntry?->execTime);
        self::assertSame(CrawlResult::error('Skipped')->toResultData(), $queueEntry->resultData);
    }

    #[Test]
    public function updateChangesFieldsOfRecord(): void
    {
        $this->subject->update(1004, [
            'exec_time' => 123,
            'result_data' => 'result',
        ]);

        $queueEntry = $this->subject->findQueueEntry(1004);
        self::assertSame(123, $queueEntry?->execTime);
        self::assertSame('result', $queueEntry->resultData);
    }

    #[Test]
    public function findPendingQueueEntryReturnsOnlyEntriesThatAreNotCrawledYet(): void
    {
        // qid 1001 has an exec_time, so it is already crawled
        self::assertNull($this->subject->findPendingQueueEntry(1001));
        self::assertSame(1001, $this->subject->findQueueEntry(1001)?->qid);
        // qid 1004 is not crawled yet
        self::assertSame(1004, $this->subject->findPendingQueueEntry(1004)?->qid);
        self::assertSame(1004, $this->subject->findQueueEntry(1004)?->qid);
    }

    #[Test]
    public function findQueueEntryReturnsNullForUnknownQueueId(): void
    {
        self::assertNull($this->subject->findQueueEntry(999999));
        self::assertNull($this->subject->findPendingQueueEntry(999999));
    }

    #[DataProvider('isPageInQueueDataProvider')]
    #[Test]
    public function isPageInQueue(
        int $pageUid,
        bool $pendingOnly,
        bool $scheduledOnly,
        int $scheduledTime,
        bool $expected
    ): void {
        self::assertSame(
            $expected,
            $this->subject->isPageInQueue($pageUid, $pendingOnly, $scheduledOnly, $scheduledTime)
        );
    }

    #[Test]
    public function cleanUpOldQueueEntries(): void
    {
        $recordsFromFixture = 15;
        $expectedRemainingRecords = 2;

        // Add records to queue repository to ensure we always have records,
        // that will not be deleted with the cleanUpOldQueueEntries-function
        $connectionForCrawlerQueue = GeneralUtility::makeInstance(ConnectionPool::class)->getConnectionForTable(
            'tx_crawler_queue'
        );

        // Done for performance reason, as it gets repeated often
        $time = time() + (7 * 24 * 60 * 60);

        for ($i = 0; $i < $expectedRemainingRecords; $i++) {
            $connectionForCrawlerQueue
                ->insert(
                    'tx_crawler_queue',
                    [
                        'exec_time' => $time,
                        'scheduled' => $time,
                        'parameters' => 'not important parameters',
                        'result_data' => 'not important result_data',
                    ]
                );
        }

        // Check total entries before cleanup
        self::assertCount($recordsFromFixture + $expectedRemainingRecords, $this->subject->findAll());

        $this->subject->cleanUpOldQueueEntries();

        // Check total entries after cleanup
        self::assertCount($expectedRemainingRecords, $this->subject->findAll());

        // Called again to test the $del === 0 path of the cleanUpOldQueueEntries method.
        $this->subject->cleanUpOldQueueEntries();
    }

    #[DataProvider('hasPendingQueueEntriesForPageDataProvider')]
    #[Test]
    public function hasPendingQueueEntriesForPage(int $pageUid, string $configurationHash, bool $expected): void
    {
        self::assertSame($expected, $this->subject->hasPendingQueueEntriesForPage($pageUid, $configurationHash));
    }

    #[DataProvider('findQueueEntriesForPageDataProvider')]
    #[Test]
    public function findQueueEntriesForPage(
        int $pageUid,
        int $itemsPerPage,
        QueueFilter $queueFilter,
        array $expected
    ): void {
        self::assertEquals($expected, array_map(
            static fn (QueueEntry $queueEntry): array => $queueEntry->toRow(),
            $this->subject->findQueueEntriesForPage($pageUid, $itemsPerPage, $queueFilter)
        ));
    }

    #[DataProvider('flushQueueDataProvider')]
    #[Test]
    public function flushQueue(QueueFilter $queueFilter, int $expected): void
    {
        $queryRepository = $this->get(QueueRepository::class);
        $this->subject->flushQueue($queueFilter);

        self::assertCount($expected, $queryRepository->findAll());
    }

    public static function flushQueueDataProvider(): iterable
    {
        yield 'Flush Entire Queue' => [
            'queueFilter' => new QueueFilter('all'),
            'expected' => 0,
        ];
        yield 'Flush Pending entries' => [
            'queueFilter' => new QueueFilter('pending'),
            'expected' => 7,
        ];
        yield 'Flush Finished entries' => [
            'queueFilter' => new QueueFilter('finished'),
            'expected' => 8,
        ];
    }

    #[DataProvider('findPendingDuplicateQueueIdsDataProvider')]
    #[Test]
    public function findPendingDuplicateQueueIds(
        bool $enableTimeslot,
        int $timestamp,
        int $currentTime,
        int $pageId,
        string $parametersHash,
        array $expected
    ): void {
        $actual = $this->subject->findPendingDuplicateQueueIds(
            $enableTimeslot,
            $timestamp,
            $currentTime,
            $pageId,
            $parametersHash
        );

        self::assertEqualsCanonicalizing($expected, $actual);
    }

    public static function findPendingDuplicateQueueIdsDataProvider(): iterable
    {
        yield 'EnableTimeslot is true and timestamp is <= current' => [
            'enableTimeslot' => true,
            'timestamp' => 10,
            'currentTime' => 12,
            'pageId' => 10,
            'parametersHash' => '',
            'expected' => [1018, 1020],
        ];
        yield 'EnableTimeslot is false and timestamp is <= current' => [
            'enableTimeslot' => false,
            'timestamp' => 11,
            'currentTime' => 11,
            'pageId' => 10,
            'parametersHash' => '',
            'expected' => [1018],
        ];
        yield 'EnableTimeslot is true and timestamp is > current' => [
            'enableTimeslot' => true,
            'timestamp' => 12,
            'currentTime' => 10,
            'pageId' => 10,
            'parametersHash' => '',
            'expected' => [1020],
        ];
        yield 'EnableTimeslot is false and timestamp is > current' => [
            'enableTimeslot' => false,
            'timestamp' => 12,
            'currentTime' => 10,
            'pageId' => 10,
            'parametersHash' => '',
            'expected' => [1020],
        ];
        yield 'EnableTimeslot is false and timestamp is > current and parameters_hash is set' => [
            'enableTimeslot' => false,
            'timestamp' => 12,
            'currentTime' => 10,
            'pageId' => 10,
            'parametersHash' => 'NotReallyAHashButWillDoForTesting',
            'expected' => [1019],
        ];
    }

    public static function isPageInQueueDataProvider(): iterable
    {
        yield 'Pending only' => [
            'pageUid' => 10,
            'pendingOnly' => true,
            'scheduledOnly' => false,
            'scheduledTime' => 0,
            'expected' => true,
        ];
        yield 'Scheduled only' => [
            'pageUid' => 16,
            'pendingOnly' => false,
            'scheduledOnly' => true,
            'scheduledTime' => 0,
            'expected' => true,
        ];
        yield 'Scheduled at a time' => [
            'pageUid' => 17,
            'pendingOnly' => false,
            'scheduledOnly' => false,
            'scheduledTime' => 4321,
            'expected' => true,
        ];
        yield 'Not existing page' => [
            'pageUid' => 40000,
            'pendingOnly' => false,
            'scheduledOnly' => false,
            'scheduledTime' => 0,
            'expected' => false,
        ];
    }

    public static function hasPendingQueueEntriesForPageDataProvider(): iterable
    {
        yield 'No record found, page not present' => [
            'pageUid' => 3000,
            'configurationHash' => '7b6919e533f334550b6f19034dfd2f81',
            'expected' => false,
        ];
        yield 'No record found, configurationHash not present' => [
            'pageUid' => 2,
            'configurationHash' => 'invalidConfigurationHash',
            'expected' => false,
        ];
        yield 'Record found - page and configurationHash are present' => [
            'pageUid' => 2,
            'configurationHash' => '7b6919e533f334550b6f19034dfd2f81',
            'expected' => true,
        ];
        yield 'Crawled record of the page and configurationHash is not pending' => [
            'pageUid' => 1002,
            'configurationHash' => '',
            'expected' => false,
        ];
    }

    public static function findQueueEntriesForPageDataProvider(): iterable
    {
        yield 'Do Flush' => [
            'pageUid' => 1002,
            'itemsPerPage' => 5,
            'queueFilter' => new QueueFilter('pending'),
            'expected' => [],
        ];
        yield 'Do Full Flush' => [
            'pageUid' => 1002,
            'itemsPerPage' => 5,
            'queueFilter' => new QueueFilter('finished'),
            'expected' => [[
                'qid' => 1002,
                'page_id' => 1002,
                'parameters' => '',
                'parameters_hash' => '',
                'configuration_hash' => '',
                'scheduled' => 0,
                'exec_time' => 10,
                'result_data' => '',
                'configuration' => 'ThirdConfiguration',
                'set_id' => 0,
            ]],
        ];
        yield 'Check that doFullFlush do not flush if doFlush is not true' => [
            'pageUid' => 2,
            'itemsPerPage' => 5,
            'queueFilter' => new QueueFilter(),
            'expected' => [[
                'qid' => 1006,
                'page_id' => 2,
                'parameters' => '',
                'parameters_hash' => '',
                'configuration_hash' => '7b6919e533f334550b6f19034dfd2f81',
                'scheduled' => 0,
                'exec_time' => 0,
                'set_id' => 123,
                'result_data' => '',
                'configuration' => 'SecondConfiguration',
            ]],
        ];
        yield 'Get entries for page_id 2001' => [
            'pageUid' => 2,
            'itemsPerPage' => 1,
            'queueFilter' => new QueueFilter(),
            'expected' => [[
                'qid' => 1006,
                'page_id' => 2,
                'parameters' => '',
                'parameters_hash' => '',
                'configuration_hash' => '7b6919e533f334550b6f19034dfd2f81',
                'scheduled' => 0,
                'exec_time' => 0,
                'set_id' => 123,
                'result_data' => '',
                'configuration' => 'SecondConfiguration',
            ]],
        ];
    }
}
