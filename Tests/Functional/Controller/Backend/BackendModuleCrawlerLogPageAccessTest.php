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
use AOE\Crawler\Controller\Backend\Helper\AccessibleQueueEntryFinder;
use AOE\Crawler\Controller\CrawlerController;
use AOE\Crawler\Converter\JsonCompatibilityConverter;
use AOE\Crawler\Domain\Repository\QueueRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The Crawler log only shows and re-crawls the queue entries of pages the backend user may see.
 */
#[CoversClass(BackendModuleCrawlerLogController::class)]
#[CoversClass(AccessibleQueueEntryFinder::class)]
final class BackendModuleCrawlerLogPageAccessTest extends FunctionalTestCase
{
    private const EDITOR = 1;
    private const ADMIN = 2;

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/queue_entries_of_accessible_and_inaccessible_pages.csv');
    }

    public static function accessibleQueueEntryDataProvider(): iterable
    {
        yield 'Editor, page with show permission' => [self::EDITOR, 12];
        yield 'Admin, page without show permission for everybody' => [self::ADMIN, 13];
        yield 'Admin, page of the other site' => [self::ADMIN, 14];
        yield 'Admin, entry without a page' => [self::ADMIN, 15];
    }

    public static function inaccessibleQueueEntryDataProvider(): iterable
    {
        yield 'Editor, page without show permission' => [self::EDITOR, 13];
        yield 'Editor, page outside the web mount' => [self::EDITOR, 14];
        yield 'Editor, entry without a page' => [self::EDITOR, 15];
        yield 'Admin, entry that does not exist' => [self::ADMIN, 999];
    }

    #[DataProvider('accessibleQueueEntryDataProvider')]
    #[Test]
    public function getQueueEntryReturnsTheEntryOfAnAccessiblePage(int $backendUserUid, int $queueId): void
    {
        $this->setUpBackendUser($backendUserUid);
        $subject = $this->createSubject($this->createStub(CrawlerController::class));

        [$queueEntry, $status] = (new \ReflectionMethod($subject, 'getQueueEntry'))->invoke($subject, $queueId);

        self::assertSame($queueId, (int) ($queueEntry['qid'] ?? 0));
        self::assertSame('OK', $status);
    }

    #[DataProvider('inaccessibleQueueEntryDataProvider')]
    #[Test]
    public function getQueueEntryReturnsNoEntryOfAnInaccessiblePage(int $backendUserUid, int $queueId): void
    {
        $this->setUpBackendUser($backendUserUid);
        $subject = $this->createSubject($this->createStub(CrawlerController::class));

        self::assertSame([[], '-'], (new \ReflectionMethod($subject, 'getQueueEntry'))->invoke($subject, $queueId));
    }

    #[DataProvider('accessibleQueueEntryDataProvider')]
    #[Test]
    public function recrawlQueueEntryCrawlsTheEntryOfAnAccessiblePage(int $backendUserUid, int $queueId): void
    {
        $this->setUpBackendUser($backendUserUid);
        $crawlerController = $this->createMock(CrawlerController::class);
        $crawlerController->expects(self::once())->method('readUrl')->with($queueId, true);
        $subject = $this->createSubject($crawlerController);

        (new \ReflectionMethod($subject, 'recrawlQueueEntry'))->invoke($subject, $queueId);
    }

    #[DataProvider('inaccessibleQueueEntryDataProvider')]
    #[Test]
    public function recrawlQueueEntryIgnoresTheEntryOfAnInaccessiblePage(int $backendUserUid, int $queueId): void
    {
        $this->setUpBackendUser($backendUserUid);
        $crawlerController = $this->createMock(CrawlerController::class);
        $crawlerController->expects(self::never())->method('readUrl');
        $subject = $this->createSubject($crawlerController);

        (new \ReflectionMethod($subject, 'recrawlQueueEntry'))->invoke($subject, $queueId);
    }

    private function createSubject(CrawlerController $crawlerController): BackendModuleCrawlerLogController
    {
        $queueRepository = $this->get(QueueRepository::class);
        $accessibleQueueEntryFinder = new AccessibleQueueEntryFinder($queueRepository);
        $subject = (new \ReflectionClass(BackendModuleCrawlerLogController::class))->newInstanceWithoutConstructor();
        \Closure::bind(
            static function (BackendModuleCrawlerLogController $subject) use (
                $accessibleQueueEntryFinder,
                $crawlerController
            ): void {
                $subject->accessibleQueueEntryFinder = $accessibleQueueEntryFinder;
                $subject->crawlerController = $crawlerController;
                $subject->jsonCompatibilityConverter = new JsonCompatibilityConverter();
                $subject->showResultLog = '1';
            },
            null,
            BackendModuleCrawlerLogController::class
        )($subject);

        return $subject;
    }
}
