<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Controller\Backend;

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

use AOE\Crawler\Controller\Backend\BackendModuleCrawlerLogController;
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Queue\CrawlPriority;
use AOE\Crawler\Queue\CrawlUrlMessageDispatcher;
use AOE\Crawler\Queue\Message\CrawlUrlMessage;
use AOE\Crawler\Value\QueueEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(BackendModuleCrawlerLogController::class)]
class BackendModuleCrawlerLogControllerTest extends UnitTestCase
{
    #[Test]
    public function dispatchRecrawlRequestDispatchesTheEntryWithHighPriority(): void
    {
        $dispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $dispatcher->expects(self::once())
            ->method('dispatch')
            ->with(new CrawlUrlMessage(42, true), 0, 0, CrawlPriority::High);
        $subject = $this->createSubjectWithDispatcher($dispatcher);

        (new \ReflectionMethod($subject, 'dispatchRecrawlRequest'))->invoke($subject, 42);
    }

    #[Test]
    public function dispatchRecrawlRequestDoesNothingWithoutQueueId(): void
    {
        $dispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $dispatcher->expects(self::never())->method('dispatch');
        $subject = $this->createSubjectWithDispatcher($dispatcher);

        (new \ReflectionMethod($subject, 'dispatchRecrawlRequest'))->invoke($subject, null);
    }

    public static function queueEntryDataProvider(): iterable
    {
        $resultData = json_encode([
            'content' => json_encode([
                'errorlog' => ['404 Not Found'],
                'log' => ['User Groups: 1'],
            ]),
        ]);
        yield 'not crawled' => [
            'showResultLog' => true,
            'resultData' => '',
            'expectedResultData' => null,
            'expectedStatus' => '-',
        ];
        yield 'crawled, with result log' => [
            'showResultLog' => true,
            'resultData' => $resultData,
            'expectedResultData' => [
                'content' => [
                    'errorlog' => ['404 Not Found'],
                    'log' => ['User Groups: 1'],
                ],
            ],
            'expectedStatus' => '404 Not Found',
        ];
        yield 'crawled, without result log' => [
            'showResultLog' => false,
            'resultData' => $resultData,
            'expectedResultData' => [
                'content' => [
                    'errorlog' => ['404 Not Found'],
                ],
            ],
            'expectedStatus' => '404 Not Found',
        ];
        yield 'return value of a callback' => [
            'showResultLog' => false,
            'resultData' => '{"content":"\\"Hi\\""}',
            'expectedResultData' => [
                'content' => 'Hi',
            ],
            'expectedStatus' => 'Error - no info, sorry!',
        ];
    }

    #[DataProvider('queueEntryDataProvider')]
    #[Test]
    public function decodeQueueEntryDecodesParametersAndResult(
        bool $showResultLog,
        string $resultData,
        ?array $expectedResultData,
        string $expectedStatus
    ): void {
        $subject = (new \ReflectionClass(BackendModuleCrawlerLogController::class))->newInstanceWithoutConstructor();

        $decoded = (new \ReflectionMethod($subject, 'decodeQueueEntry'))->invoke(
            $subject,
            $this->createQueueEntry($resultData),
            $showResultLog
        );

        self::assertSame([$this->getExpectedRow($expectedResultData), $expectedStatus], $decoded);
    }

    #[Test]
    public function decodeQueueEntryHasNoParametersIfTheyAreInvalid(): void
    {
        $subject = (new \ReflectionClass(BackendModuleCrawlerLogController::class))->newInstanceWithoutConstructor();

        [$row] = (new \ReflectionMethod($subject, 'decodeQueueEntry'))->invoke($subject, new QueueEntry(
            qid: 12,
            parameters: 'invalid',
        ), true);

        self::assertNull($row['parameters']);
    }

    #[Test]
    public function getQueueEntryReturnsNoEntryAndNotCrawledStatusIfQueueEntryDoesNotExist(): void
    {
        $subject = $this->createSubjectWithQueueRepository($this->createQueueRepository(12, null));

        self::assertSame([[], '-'], (new \ReflectionMethod($subject, 'getQueueEntry'))->invoke($subject, 12, true));
    }

    #[Test]
    public function getQueueEntryReturnsDecodedQueueEntryAndItsStatus(): void
    {
        $resultData = (string) json_encode([
            'content' => json_encode([
                'errorlog' => ['404 Not Found'],
            ]),
        ]);
        $subject = $this->createSubjectWithQueueRepository(
            $this->createQueueRepository(12, $this->createQueueEntry($resultData))
        );

        self::assertSame([$this->getExpectedRow([
            'content' => [
                'errorlog' => ['404 Not Found'],
            ],
        ]), '404 Not Found'], (new \ReflectionMethod($subject, 'getQueueEntry'))->invoke($subject, 12, true));
    }

    private function createQueueEntry(string $resultData): QueueEntry
    {
        return new QueueEntry(
            qid: 12,
            pageId: 5,
            parameters: '{"url":"https:\\/\\/example.com\\/"}',
            parametersHash: 'parameters-hash',
            configurationHash: 'configuration-hash',
            scheduled: 100,
            execTime: 200,
            setId: 34,
            resultData: $resultData,
            configuration: 'default',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function getExpectedRow(?array $expectedResultData): array
    {
        return [
            'qid' => 12,
            'page_id' => 5,
            'parameters' => [
                'url' => 'https://example.com/',
            ],
            'parameters_hash' => 'parameters-hash',
            'configuration_hash' => 'configuration-hash',
            'scheduled' => 100,
            'exec_time' => 200,
            'set_id' => 34,
            'result_data' => $expectedResultData,
            'configuration' => 'default',
        ];
    }

    private function createSubjectWithQueueRepository(
        QueueRepository $queueRepository
    ): BackendModuleCrawlerLogController {
        $subject = (new \ReflectionClass(BackendModuleCrawlerLogController::class))->newInstanceWithoutConstructor();
        \Closure::bind(
            static function (BackendModuleCrawlerLogController $subject) use ($queueRepository): void {
                $subject->queueRepository = $queueRepository;
            },
            null,
            BackendModuleCrawlerLogController::class
        )($subject);
        return $subject;
    }

    /**
     * A queue repository that returns the given entry for the qid, also if it is crawled already
     */
    private function createQueueRepository(int $queueId, ?QueueEntry $queueEntry): QueueRepository
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::once())
            ->method('getQueueEntriesByQid')
            ->with($queueId, true)
            ->willReturn($queueEntry);
        return $queueRepository;
    }

    private function createSubjectWithDispatcher(
        CrawlUrlMessageDispatcher $dispatcher
    ): BackendModuleCrawlerLogController {
        $subject = (new \ReflectionClass(BackendModuleCrawlerLogController::class))->newInstanceWithoutConstructor();
        \Closure::bind(
            static function (BackendModuleCrawlerLogController $subject) use ($dispatcher): void {
                $subject->crawlUrlMessageDispatcher = $dispatcher;
            },
            null,
            BackendModuleCrawlerLogController::class
        )($subject);

        return $subject;
    }
}
