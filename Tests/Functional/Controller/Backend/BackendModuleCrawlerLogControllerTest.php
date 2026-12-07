<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Controller\Backend;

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
use AOE\Crawler\Controller\Backend\Helper\CrawlerLogPageTree;
use AOE\Crawler\Controller\Backend\Value\CrawlerLogRequest;
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Service\BackendModuleLogService;
use AOE\Crawler\Tests\Functional\LanguageServiceTestTrait;
use AOE\Crawler\Value\QueueFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(BackendModuleCrawlerLogController::class)]
final class BackendModuleCrawlerLogControllerTest extends FunctionalTestCase
{
    use LanguageServiceTestTrait;

    protected array $coreExtensionsToLoad = ['info', 'seo'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Helper/Fixtures/pages.csv');
        $this->setupLanguageService();
        $backendUser = $this->getMockBuilder(BackendUserAuthentication::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isAdmin', 'getTSConfig', 'getPagePermsClause', 'isInWebMount', 'backendCheckLogin'])
            ->getMock();
        $backendUser->method('getPagePermsClause')->willReturn('1=1');
        $backendUser->method('isInWebMount')->willReturn(1);
        $GLOBALS['BE_USER'] = $backendUser;
    }

    /**
     * Each page of the page tree gets its log rows, the CSV rows of all pages are collected.
     */
    #[Test]
    public function getLogEntriesForPageTreeAddsTheLogRowsOfEachPage(): void
    {
        $logRequest = new CrawlerLogRequest(
            pageUid: 5,
            setId: 3,
            logDisplay: 'finished',
            itemsPerPage: 50,
            showResultLog: true,
            showFeVars: false,
            logDepth: 1,
            isCsvExportRequested: true,
        );

        $requestedPageUids = [];
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::never())->method('flushQueue');
        $queueRepository->expects(self::exactly(3))
            ->method('findQueueEntriesForPage')
            ->willReturnCallback(static function (int $pageUid, int $itemsPerPage, QueueFilter $queueFilter) use (
                &$requestedPageUids
            ): array {
                $requestedPageUids[] = $pageUid;
                self::assertSame(50, $itemsPerPage);
                self::assertEquals(new QueueFilter('finished'), $queueFilter);
                return [];
            });

        $backendModuleLogService = $this->createMock(BackendModuleLogService::class);
        $backendModuleLogService->expects(self::exactly(3))
            ->method('addRows')
            ->willReturnCallback(static function (
                array $logEntriesForPage,
                int $setId,
                string $titleHtml,
                bool $showResultLog,
                bool $showFeVars,
                bool $isCsvExport
            ): array {
                self::assertSame(3, $setId);
                self::assertTrue($showResultLog);
                self::assertFalse($showFeVars);
                self::assertTrue($isCsvExport);
                $pageTitle = substr($titleHtml, (int) strrpos($titleHtml, 'Page '));
                return [[[
                    'title' => $pageTitle,
                ]], [[
                    'csv' => $pageTitle,
                ]]];
            });

        $subject = $this->createSubject($queueRepository, $backendModuleLogService, 5);

        [$logEntriesPerPage, $csvRows] = (new \ReflectionMethod($subject, 'getLogEntriesForPageTree'))
            ->invoke($subject, $logRequest);

        self::assertSame([5, 7, 8], $requestedPageUids);
        self::assertSame([
            [[
                'title' => 'Page 1.5 - Uid 5',
            ]],
            [[
                'title' => 'Page 1.5.7 - Uid 7',
            ]],
            [[
                'title' => 'Page 1.5.8 - Uid 8',
            ]],
        ], $logEntriesPerPage);
        self::assertSame([
            [
                'csv' => 'Page 1.5 - Uid 5',
            ],
            [
                'csv' => 'Page 1.5.7 - Uid 7',
            ],
            [
                'csv' => 'Page 1.5.8 - Uid 8',
            ],
        ], $csvRows);
    }

    #[Test]
    public function getLogEntriesForPageTreeFlushesTheQueueFirstIfRequested(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::once())->method('flushQueue')->with(new QueueFilter('pending'));
        $queueRepository->method('findQueueEntriesForPage')->willReturn([]);
        $backendModuleLogService = $this->createMock(BackendModuleLogService::class);
        $backendModuleLogService->method('addRows')->willReturn([[[]], []]);

        $subject = $this->createSubject($queueRepository, $backendModuleLogService, 5);

        (new \ReflectionMethod($subject, 'getLogEntriesForPageTree'))->invoke(
            $subject,
            new CrawlerLogRequest(pageUid: 5, logDisplay: 'pending', isFlushRequested: true)
        );
    }

    private function createSubject(
        QueueRepository $queueRepository,
        BackendModuleLogService $backendModuleLogService,
        int $pageUid
    ): BackendModuleCrawlerLogController {
        $crawlerLogPageTree = $this->get(CrawlerLogPageTree::class);
        $subject = (new \ReflectionClass(BackendModuleCrawlerLogController::class))->newInstanceWithoutConstructor();
        \Closure::bind(
            static function (BackendModuleCrawlerLogController $subject) use (
                $queueRepository,
                $backendModuleLogService,
                $crawlerLogPageTree,
                $pageUid
            ): void {
                $subject->queueRepository = $queueRepository;
                $subject->backendModuleLogService = $backendModuleLogService;
                $subject->crawlerLogPageTree = $crawlerLogPageTree;
                $subject->pageUid = $pageUid;
            },
            null,
            BackendModuleCrawlerLogController::class
        )($subject);

        return $subject;
    }
}
