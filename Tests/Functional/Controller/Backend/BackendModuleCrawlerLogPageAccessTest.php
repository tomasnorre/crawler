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
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Queue\CrawlPriority;
use AOE\Crawler\Queue\CrawlUrlMessageDispatcher;
use AOE\Crawler\Queue\Message\CrawlUrlMessage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The Crawler log only shows and re-crawls the queue entries of pages the backend user may see.
 */
#[CoversClass(BackendModuleCrawlerLogController::class)]
final class BackendModuleCrawlerLogPageAccessTest extends FunctionalTestCase
{
    private const EDITOR = 1;
    private const ADMIN = 2;

    protected array $coreExtensionsToLoad = ['info', 'seo'];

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
        $subject = $this->createSubject($this->createStub(CrawlUrlMessageDispatcher::class));

        [$queueEntry] = (new \ReflectionMethod($subject, 'getQueueEntry'))->invoke($subject, $queueId, true);

        self::assertSame($queueId, $queueEntry['qid'] ?? null);
    }

    #[DataProvider('inaccessibleQueueEntryDataProvider')]
    #[Test]
    public function getQueueEntryReturnsNoEntryOfAnInaccessiblePage(int $backendUserUid, int $queueId): void
    {
        $this->setUpBackendUser($backendUserUid);
        $subject = $this->createSubject($this->createStub(CrawlUrlMessageDispatcher::class));

        self::assertSame([[], '-'], (new \ReflectionMethod($subject, 'getQueueEntry'))->invoke(
            $subject,
            $queueId,
            true
        ));
    }

    #[DataProvider('accessibleQueueEntryDataProvider')]
    #[Test]
    public function dispatchRecrawlRequestRecrawlsTheEntryOfAnAccessiblePage(int $backendUserUid, int $queueId): void
    {
        $this->setUpBackendUser($backendUserUid);
        $dispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $dispatcher->expects(self::once())
            ->method('dispatch')
            ->with(new CrawlUrlMessage($queueId, true), 0, 0, CrawlPriority::High);
        $subject = $this->createSubject($dispatcher);

        (new \ReflectionMethod($subject, 'dispatchRecrawlRequest'))->invoke($subject, $queueId);
    }

    #[DataProvider('inaccessibleQueueEntryDataProvider')]
    #[Test]
    public function dispatchRecrawlRequestIgnoresTheEntryOfAnInaccessiblePage(int $backendUserUid, int $queueId): void
    {
        $this->setUpBackendUser($backendUserUid);
        $dispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $dispatcher->expects(self::never())->method('dispatch');
        $subject = $this->createSubject($dispatcher);

        (new \ReflectionMethod($subject, 'dispatchRecrawlRequest'))->invoke($subject, $queueId);
    }

    private function createSubject(CrawlUrlMessageDispatcher $dispatcher): BackendModuleCrawlerLogController
    {
        $queueRepository = $this->get(QueueRepository::class);
        $subject = (new \ReflectionClass(BackendModuleCrawlerLogController::class))->newInstanceWithoutConstructor();
        \Closure::bind(
            static function (BackendModuleCrawlerLogController $subject) use ($queueRepository, $dispatcher): void {
                $subject->queueRepository = $queueRepository;
                $subject->crawlUrlMessageDispatcher = $dispatcher;
            },
            null,
            BackendModuleCrawlerLogController::class
        )($subject);

        return $subject;
    }
}
