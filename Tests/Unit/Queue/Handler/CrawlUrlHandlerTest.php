<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Queue\Handler;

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

use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Event\AfterQueueItemAddedEvent;
use AOE\Crawler\Event\BeforeQueueItemAddedEvent;
use AOE\Crawler\Queue\Handler\CrawlUrlHandler;
use AOE\Crawler\Queue\Message\CrawlUrlMessage;
use AOE\Crawler\Queue\QueueExecutor;
use AOE\Crawler\Service\PageSkipReasonResolver;
use AOE\Crawler\Tests\Unit\FrozenClock;
use AOE\Crawler\Value\CrawlResult;
use AOE\Crawler\Value\QueueEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(CrawlUrlHandler::class)]
#[CoversClass(CrawlUrlMessage::class)]
class CrawlUrlHandlerTest extends UnitTestCase
{
    private QueueRepository&MockObject $queueRepository;
    private QueueExecutor&MockObject $queueExecutor;
    private EventDispatcherInterface&MockObject $eventDispatcher;
    private PageSkipReasonResolver&MockObject $pageSkipReasonResolver;
    private CrawlUrlHandler $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->queueRepository = $this->createMock(QueueRepository::class);
        $this->queueExecutor = $this->createMock(QueueExecutor::class);
        $this->eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $this->pageSkipReasonResolver = $this->createMock(PageSkipReasonResolver::class);
        $this->subject = new CrawlUrlHandler(
            $this->queueRepository,
            $this->queueExecutor,
            $this->eventDispatcher,
            new FrozenClock(1_000_000),
            $this->pageSkipReasonResolver,
        );
    }

    #[Test]
    public function doesNothingIfQueueRecordIsNotFoundOrAlreadyCrawled(): void
    {
        $this->queueRepository->method('findPendingQueueEntry')->with(12)->willReturn(null);
        $this->queueExecutor->expects(self::never())->method('executeQueueEntry');
        $this->queueRepository->expects(self::never())->method('markAsCrawled');
        $this->queueRepository->expects(self::never())->method('saveCrawlResult');
        $this->eventDispatcher->expects(self::never())->method('dispatch');
        $this->pageSkipReasonResolver->expects(self::never())->method('getExclusionReason');

        self::assertNull(($this->subject)(new CrawlUrlMessage(12)));
    }

    #[Test]
    public function doesNotCrawlQueueRecordOfPageExcludedFromCrawling(): void
    {
        $this->queueRepository->method('findPendingQueueEntry')->with(12)->willReturn(new QueueEntry(
            qid: 12,
            pageId: 7,
            parameters: '{"url":"https://example.com/"}',
        ));
        $this->pageSkipReasonResolver->expects(self::once())->method('getExclusionReason')->with(7)
            ->willReturn('Because page is excluded from crawling');
        $this->queueExecutor->expects(self::never())->method('executeQueueEntry');
        $this->eventDispatcher->expects(self::never())->method('dispatch');
        $this->queueRepository->expects(self::once())->method('markAsCrawled')->with(
            12,
            1_000_000,
            CrawlResult::error('Skipped: Because page is excluded from crawling')
        );

        self::assertNull(($this->subject)(new CrawlUrlMessage(12)));
    }

    #[Test]
    public function crawlsQueueRecordOfPageNotExcludedFromCrawling(): void
    {
        $queueEntry = new QueueEntry(qid: 12, pageId: 7, parameters: '{"url":"https://example.com/"}');
        $this->queueRepository->method('findPendingQueueEntry')->with(12)->willReturn($queueEntry);
        $this->pageSkipReasonResolver->expects(self::once())->method('getExclusionReason')->with(7)->willReturn(null);
        $this->eventDispatcher->method('dispatch')->willReturnArgument(0);
        $result = CrawlResult::fromContent([]);
        $this->queueExecutor->expects(self::once())->method('executeQueueEntry')->with($queueEntry)->willReturn(
            $result
        );

        self::assertSame($result, ($this->subject)(new CrawlUrlMessage(12)));
    }

    #[Test]
    public function crawlsQueueRecordAndStoresResult(): void
    {
        $queueEntry = new QueueEntry(qid: 12, parameters: '{"url":"https://example.com/"}', setId: 34);
        $modifiedQueueEntry = new QueueEntry(qid: 12, parameters: '{"url":"https://example.com/other"}', setId: 34);
        $result = CrawlResult::fromContent([
            'vars' => [
                'status' => '200 OK',
            ],
        ]);

        $changedResult = CrawlResult::error('Changed by a listener');

        $this->queueRepository->method('findQueueEntry')->with(12)->willReturn($queueEntry);
        // The record has no page_id, fx. a callback
        $this->pageSkipReasonResolver->expects(self::once())->method('getExclusionReason')->with(0)->willReturn(null);
        $this->eventDispatcher->expects(self::exactly(2))->method('dispatch')->willReturnCallback(
            static function (object $event) use ($queueEntry, $modifiedQueueEntry, $result, $changedResult): object {
                if ($event instanceof BeforeQueueItemAddedEvent) {
                    self::assertSame(12, $event->getQueueId());
                    self::assertSame($queueEntry->toRow(), $event->getQueueRecord());
                    $event->setQueueRecord($modifiedQueueEntry->toRow());
                }
                if ($event instanceof AfterQueueItemAddedEvent) {
                    self::assertSame(12, $event->getQueueId());
                    self::assertSame($result, $event->getCrawlResult());
                    $event->setCrawlResult($changedResult);
                }
                return $event;
            }
        );
        $this->queueExecutor->expects(self::once())->method('executeQueueEntry')
            ->with($modifiedQueueEntry)
            ->willReturn($result);

        $repositoryCalls = [];
        $this->queueRepository->expects(self::once())->method('markAsCrawled')->willReturnCallback(
            static function (int $queueId, int $execTime, ?CrawlResult $result = null) use (&$repositoryCalls): void {
                $repositoryCalls[] = ['markAsCrawled', $queueId, $execTime, $result];
            }
        );
        $this->queueRepository->expects(self::once())->method('saveCrawlResult')->willReturnCallback(
            static function (int $queueId, CrawlResult $result) use (&$repositoryCalls): void {
                $repositoryCalls[] = ['saveCrawlResult', $queueId, $result];
            }
        );

        self::assertSame($result, ($this->subject)(new CrawlUrlMessage(12, true)));

        // First the record is locked by marking it as crawled, then the result is stored
        self::assertSame([
            ['markAsCrawled', 12, 1_000_000, null],
            ['saveCrawlResult', 12, $changedResult],
        ], $repositoryCalls);
    }
}
