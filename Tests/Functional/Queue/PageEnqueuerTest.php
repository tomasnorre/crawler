<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Queue;

/*
 * (c) 2020 AOE GmbH <dev@aoe.com>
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
use AOE\Crawler\Queue\Message\CrawlUrlMessage;
use AOE\Crawler\Queue\PageEnqueuer;
use AOE\Crawler\Service\ExcludeStringExpander;
use AOE\Crawler\Tests\Functional\QueueEntryWriterTestTrait;
use AOE\Crawler\Tests\Unit\FrozenClock;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class PageEnqueuerTest extends FunctionalTestCase
{
    use QueueEntryWriterTestTrait;

    protected array $coreExtensionsToLoad = ['info'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    /**
     * @var PageEnqueuer
     */
    protected $subject;

    /**
     * @var CrawlUrlMessage[]
     */
    private array $dispatchedMessages = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setupExtensionSettings();

        $messageBus = $this->createStub(MessageBusInterface::class);
        $messageBus->method('dispatch')->willReturnCallback(function (object $message): Envelope {
            $this->dispatchedMessages[] = $message;
            return new Envelope($message);
        });

        $queueEntryWriter = $this->createQueueEntryWriter($messageBus, clock: new FrozenClock(100000));

        $this->subject = new PageEnqueuer(
            $queueEntryWriter,
            $this->createPageConfigurationResolver(),
            $this->get(PageRepository::class),
            new ExcludeStringExpander(),
        );
    }

    /**
     * This test is used to check that the api will not create duplicate entries for
     * two pages which should both be crawled in the past, because it is only needed one times.
     * The testcase uses a TSConfig crawler configuration.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function canNotCreateDuplicateQueueEntriesForTwoPagesInThePast(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../data/canNotAddDuplicatePagesToQueue.csv');

        $this->subject->enqueue(5, 9998);
        $this->subject->enqueue(5, 3422);

        self::assertSame(1, $this->countUnprocessedQueueEntries());
        self::assertCount(1, $this->dispatchedMessages);
    }

    /**
     * This test should check that the api does not create two queue entries for
     * two pages which should be crawled at the same time in the future.
     * The testcase uses a TSConfig crawler configuration.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function canNotCreateDuplicateForTwoPagesInTheFutureWithTheSameTimestamp(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../data/canNotAddDuplicatePagesToQueue.csv');

        $this->subject->enqueue(5, 100001);
        $this->subject->enqueue(5, 100001);

        self::assertSame(1, $this->countUnprocessedQueueEntries());
        self::assertCount(1, $this->dispatchedMessages);
    }

    /**
     * This test is used to check that the api can be used to schedule one page two times
     * for a different timestamp in the future.
     * The testcase uses a TSConfig crawler configuration.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function canCreateTwoQueueEntriesForDifferentTimestampsInTheFuture(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../data/canNotAddDuplicatePagesToQueue.csv');

        $this->subject->enqueue(5, 100011);
        $this->subject->enqueue(5, 200014);

        self::assertSame(2, $this->countUnprocessedQueueEntries());
        self::assertCount(2, $this->dispatchedMessages);
    }

    private function countUnprocessedQueueEntries(): int
    {
        return GeneralUtility::makeInstance(ConnectionPool::class)
            ->getConnectionForTable(QueueRepository::TABLE_NAME)
            ->count('*', QueueRepository::TABLE_NAME, [
                'exec_time' => 0,
            ]);
    }

    private function setupExtensionSettings(): void
    {
        $configuration = [
            'maxCompileUrls' => '10000',
            'crawlHiddenPages' => '0',
            'enableTimeslot' => '1',
            'makeDirectRequests' => '0',
            'frontendBasePath' => '/',
            'cleanUpOldQueueEntries' => '1',
            'cleanUpProcessedAge' => '2',
            'cleanUpScheduledAge' => '7',
        ];
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = $configuration;
    }
}
