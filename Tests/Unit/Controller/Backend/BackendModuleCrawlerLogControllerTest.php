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
use AOE\Crawler\Controller\Backend\Helper\BackendModuleUrlBuilder;
use AOE\Crawler\Controller\Backend\Helper\CrawlerLogCsvDownload;
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Queue\CrawlPriority;
use AOE\Crawler\Queue\CrawlUrlMessageDispatcher;
use AOE\Crawler\Queue\Message\CrawlUrlMessage;
use AOE\Crawler\Value\QueueEntry;
use AOE\Crawler\Writer\FileWriter\CsvWriter\Interface\CsvWriterInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\ResponseFactory;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(BackendModuleCrawlerLogController::class)]
class BackendModuleCrawlerLogControllerTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['LANG'], $GLOBALS['BE_USER']);
        parent::tearDown();
    }

    #[Test]
    public function getBackendModuleUrlBuildsTheUrlOfTheCrawlerLog(): void
    {
        $url = new Uri('/typo3/module/web/site/crawler/log?id=5');
        $backendModuleUrlBuilder = $this->createMock(BackendModuleUrlBuilder::class);
        $backendModuleUrlBuilder->expects(self::once())->method('buildModuleUrl')
            ->with([], 'web_site_crawler_log')
            ->willReturn($url);
        $subject = (new \ReflectionClass(BackendModuleCrawlerLogController::class))->newInstanceWithoutConstructor();
        \Closure::bind(
            static function (BackendModuleCrawlerLogController $subject) use ($backendModuleUrlBuilder): void {
                $subject->backendModuleUrlBuilder = $backendModuleUrlBuilder;
            },
            null,
            BackendModuleCrawlerLogController::class
        )($subject);

        self::assertSame($url, (new \ReflectionMethod($subject, 'getBackendModuleUrl'))->invoke($subject));
    }

    #[Test]
    public function createCsvDownloadReturnsTheDownloadOfTheRows(): void
    {
        $csvRows = [[
            'qid' => 12,
        ]];
        $csvWriter = $this->createMock(CsvWriterInterface::class);
        $csvWriter->expects(self::once())->method('arrayToCsv')->with($csvRows)->willReturn("qid\r\n12");
        $subject = $this->createSubjectWithCsvWriter($csvWriter);

        $download = (new \ReflectionMethod($subject, 'createCsvDownload'))->invoke($subject, $csvRows);

        self::assertInstanceOf(ResponseInterface::class, $download);
        self::assertSame("qid\r\n12", (string) $download->getBody());
    }

    #[Test]
    public function createCsvDownloadWarnsInsteadOfExportingNoRows(): void
    {
        $languageService = $this->createStub(LanguageService::class);
        $languageService->method('sL')->willReturn('Nothing to export');
        $GLOBALS['LANG'] = $languageService;
        $flashMessageQueue = $this->createMock(FlashMessageQueue::class);
        $flashMessageQueue->expects(self::once())->method('enqueue')->with(self::callback(
            static fn (FlashMessage $message): bool => $message->getMessage() === 'Nothing to export'
                && $message->getSeverity() === ContextualFeedbackSeverity::WARNING
        ));
        $csvWriter = $this->createMock(CsvWriterInterface::class);
        $csvWriter->expects(self::never())->method('arrayToCsv');
        $subject = $this->createSubjectWithCsvWriter($csvWriter);
        $moduleTemplate = (new \ReflectionClass(ModuleTemplate::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty($moduleTemplate, 'flashMessageQueue'))->setValue($moduleTemplate, $flashMessageQueue);
        (new \ReflectionProperty($subject, 'moduleTemplate'))->setValue($subject, $moduleTemplate);

        self::assertNull((new \ReflectionMethod($subject, 'createCsvDownload'))->invoke($subject, []));
    }

    #[Test]
    public function dispatchRecrawlRequestDispatchesTheEntryWithHighPriority(): void
    {
        $this->setUpBackendUserWithAdminRights(true);
        $dispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $dispatcher->expects(self::once())
            ->method('dispatch')
            ->with(new CrawlUrlMessage(42, true), 0, 0, CrawlPriority::High);
        $subject = $this->createSubjectWithDispatcher(
            $dispatcher,
            $this->createQueueRepository(42, new QueueEntry(qid: 42))
        );

        (new \ReflectionMethod($subject, 'dispatchRecrawlRequest'))->invoke($subject, 42);
    }

    #[Test]
    public function dispatchRecrawlRequestIgnoresAnEntryTheBackendUserMayNotSee(): void
    {
        $this->setUpBackendUserWithAdminRights(false);
        $dispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $dispatcher->expects(self::never())->method('dispatch');
        $subject = $this->createSubjectWithDispatcher(
            $dispatcher,
            $this->createQueueRepository(42, new QueueEntry(qid: 42))
        );

        (new \ReflectionMethod($subject, 'dispatchRecrawlRequest'))->invoke($subject, 42);
    }

    #[Test]
    public function dispatchRecrawlRequestDoesNothingWithoutQueueId(): void
    {
        $dispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $dispatcher->expects(self::never())->method('dispatch');
        $subject = $this->createSubjectWithDispatcher($dispatcher, $this->createStub(QueueRepository::class));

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
        $this->setUpBackendUserWithAdminRights(true);
        $resultData = (string) json_encode([
            'content' => json_encode([
                'errorlog' => ['404 Not Found'],
            ]),
        ]);
        $subject = $this->createSubjectWithQueueRepository(
            $this->createQueueRepository(12, new QueueEntry(qid: 12, resultData: $resultData))
        );

        [$row, $status] = (new \ReflectionMethod($subject, 'getQueueEntry'))->invoke($subject, 12, true);

        self::assertSame(12, $row['qid']);
        self::assertSame([
            'content' => [
                'errorlog' => ['404 Not Found'],
            ],
        ], $row['result_data']);
        self::assertSame('404 Not Found', $status);
    }

    #[Test]
    public function getQueueEntryReturnsNoEntryIfTheBackendUserMayNotSeeIt(): void
    {
        $this->setUpBackendUserWithAdminRights(false);
        $subject = $this->createSubjectWithQueueRepository(
            $this->createQueueRepository(12, new QueueEntry(qid: 12))
        );

        self::assertSame([[], '-'], (new \ReflectionMethod($subject, 'getQueueEntry'))->invoke($subject, 12, true));
    }

    /**
     * Only admins may see queue entries without a page, which needs no database to check
     */
    private function setUpBackendUserWithAdminRights(bool $isAdmin): void
    {
        $backendUser = $this->createMock(BackendUserAuthentication::class);
        $backendUser->expects(self::once())
            ->method('getPagePermsClause')
            ->with(Permission::PAGE_SHOW)
            ->willReturn('1=1');
        $backendUser->method('isAdmin')->willReturn($isAdmin);
        $GLOBALS['BE_USER'] = $backendUser;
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
            ->method('findQueueEntry')
            ->with($queueId)
            ->willReturn($queueEntry);
        return $queueRepository;
    }

    private function createSubjectWithCsvWriter(CsvWriterInterface $csvWriter): BackendModuleCrawlerLogController
    {
        $csvDownload = new CrawlerLogCsvDownload($csvWriter, new ResponseFactory(), new StreamFactory());
        $subject = (new \ReflectionClass(BackendModuleCrawlerLogController::class))->newInstanceWithoutConstructor();
        \Closure::bind(
            static function (BackendModuleCrawlerLogController $subject) use ($csvDownload): void {
                $subject->crawlerLogCsvDownload = $csvDownload;
            },
            null,
            BackendModuleCrawlerLogController::class
        )($subject);

        return $subject;
    }

    private function createSubjectWithDispatcher(
        CrawlUrlMessageDispatcher $dispatcher,
        QueueRepository $queueRepository
    ): BackendModuleCrawlerLogController {
        $subject = (new \ReflectionClass(BackendModuleCrawlerLogController::class))->newInstanceWithoutConstructor();
        \Closure::bind(
            static function (BackendModuleCrawlerLogController $subject) use ($dispatcher, $queueRepository): void {
                $subject->queueRepository = $queueRepository;
                $subject->crawlUrlMessageDispatcher = $dispatcher;
            },
            null,
            BackendModuleCrawlerLogController::class
        )($subject);

        return $subject;
    }
}
