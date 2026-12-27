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
use AOE\Crawler\Controller\Backend\Helper\AccessibleQueueEntryFinder;
use AOE\Crawler\Controller\CrawlerController;
use AOE\Crawler\Converter\JsonCompatibilityConverter;
use AOE\Crawler\Domain\Repository\QueueRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Only admins may see queue entries without a page, which needs no database to check
 */
#[CoversClass(BackendModuleCrawlerLogController::class)]
#[CoversClass(AccessibleQueueEntryFinder::class)]
final class BackendModuleCrawlerLogControllerTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['BE_USER']);
        parent::tearDown();
    }

    public static function displayedContentDataProvider(): iterable
    {
        $content = [
            'errorlog' => ['404 Not Found'],
            'log' => ['User Groups: 1'],
        ];
        yield 'with result log' => ['1', $content, $content, '404 Not Found'];
        yield 'without result log' => [
            '0',
            $content,
            [
                'errorlog' => ['404 Not Found'],
            ],
            '404 Not Found',
        ];
    }

    #[DataProvider('displayedContentDataProvider')]
    #[Test]
    public function getQueueEntryReturnsTheDecodedEntryAndItsStatus(
        string $showResultLog,
        array $content,
        array $expectedContent,
        string $expectedStatus
    ): void {
        $this->setUpBackendUserWithAdminRights(true);
        $subject = $this->createSubject(
            $this->createStub(CrawlerController::class),
            $this->createQueueEntryRow($content),
            $showResultLog
        );

        self::assertSame([[
            'qid' => 12,
            'page_id' => 0,
            'parameters' => [
                'url' => 'https://example.com/',
            ],
            'result_data' => [
                'content' => $expectedContent,
            ],
        ], $expectedStatus], (new \ReflectionMethod($subject, 'getQueueEntry'))->invoke($subject, '12'));
    }

    #[Test]
    public function getQueueEntryKeepsContentWithoutResultLog(): void
    {
        $this->setUpBackendUserWithAdminRights(true);
        $subject = $this->createSubject(
            $this->createStub(CrawlerController::class),
            $this->createQueueEntryRow(true),
            '0'
        );

        [$queueEntry] = (new \ReflectionMethod($subject, 'getQueueEntry'))->invoke($subject, '12');

        self::assertSame(false, $queueEntry['result_data']['content']);
    }

    #[Test]
    public function getQueueEntryReturnsNoEntryIfItDoesNotExist(): void
    {
        $subject = $this->createSubject($this->createStub(CrawlerController::class), false);

        self::assertSame([[], '-'], (new \ReflectionMethod($subject, 'getQueueEntry'))->invoke($subject, '12'));
    }

    #[Test]
    public function getQueueEntryReturnsNoEntryIfTheBackendUserMayNotSeeIt(): void
    {
        $this->setUpBackendUserWithAdminRights(false);
        $subject = $this->createSubject(
            $this->createStub(CrawlerController::class),
            $this->createQueueEntryRow([])
        );

        self::assertSame([[], '-'], (new \ReflectionMethod($subject, 'getQueueEntry'))->invoke($subject, '12'));
    }

    #[Test]
    public function recrawlQueueEntryCrawlsTheEntry(): void
    {
        $this->setUpBackendUserWithAdminRights(true);
        $crawlerController = $this->createMock(CrawlerController::class);
        $crawlerController->expects(self::once())->method('readUrl')->with(12, true);
        $subject = $this->createSubject($crawlerController, $this->createQueueEntryRow([]));

        (new \ReflectionMethod($subject, 'recrawlQueueEntry'))->invoke($subject, 12);
    }

    #[Test]
    public function recrawlQueueEntryIgnoresAnEntryTheBackendUserMayNotSee(): void
    {
        $this->setUpBackendUserWithAdminRights(false);
        $crawlerController = $this->createMock(CrawlerController::class);
        $crawlerController->expects(self::never())->method('readUrl');
        $subject = $this->createSubject($crawlerController, $this->createQueueEntryRow([]));

        (new \ReflectionMethod($subject, 'recrawlQueueEntry'))->invoke($subject, 12);
    }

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

    /**
     * @return array<string, mixed>
     */
    private function createQueueEntryRow(array|bool $content): array
    {
        return [
            'qid' => 12,
            'page_id' => 0,
            'parameters' => '{"url":"https:\\/\\/example.com\\/"}',
            'result_data' => json_encode([
                'content' => json_encode($content),
            ]),
        ];
    }

    private function createSubject(
        CrawlerController $crawlerController,
        array|false $queueEntryRow,
        string $showResultLog = '0'
    ): BackendModuleCrawlerLogController {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::once())
            ->method('getQueueEntriesByQid')
            ->with(12, true)
            ->willReturn($queueEntryRow);
        $accessibleQueueEntryFinder = new AccessibleQueueEntryFinder($queueRepository);
        $subject = (new \ReflectionClass(BackendModuleCrawlerLogController::class))->newInstanceWithoutConstructor();
        \Closure::bind(
            static function (BackendModuleCrawlerLogController $subject) use (
                $accessibleQueueEntryFinder,
                $crawlerController,
                $showResultLog
            ): void {
                $subject->accessibleQueueEntryFinder = $accessibleQueueEntryFinder;
                $subject->crawlerController = $crawlerController;
                $subject->jsonCompatibilityConverter = new JsonCompatibilityConverter();
                $subject->showResultLog = $showResultLog;
            },
            null,
            BackendModuleCrawlerLogController::class
        )($subject);

        return $subject;
    }
}
