<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Queue;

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
use AOE\Crawler\Configuration\ExtensionSettings;
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Event\AfterUrlAddedToQueueEvent;
use AOE\Crawler\Queue\CrawlPriority;
use AOE\Crawler\Queue\CrawlRun;
use AOE\Crawler\Queue\CrawlRunMode;
use AOE\Crawler\Queue\CrawlUrlMessageDispatcher;
use AOE\Crawler\Queue\Message\CrawlUrlMessage;
use AOE\Crawler\Queue\QueueEntryWriter;
use AOE\Crawler\Service\PageUrlBuilder;
use AOE\Crawler\Sitemap\SitemapUrlBuilder;
use AOE\Crawler\Tests\Unit\FrozenClock;
use AOE\Crawler\Value\CrawlerConfiguration;
use AOE\Crawler\Value\QueueEntry;
use AOE\Crawler\Value\UrlListEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(QueueEntryWriter::class)]
class QueueEntryWriterTest extends UnitTestCase
{
    /**
     * The full minute of the runs that start at 1_000_000, the scheduled time of their first URLs
     */
    private const SCHEDULED_MINUTE = 999_960;

    #[Test]
    public function addUrlsOfConfigurationCollectsDownloadUrlsAndSkipsUrlsAlreadyHandledInTheRun(): void
    {
        $run = new CrawlRun(1_000_000, 30, mode: CrawlRunMode::CollectDownloadUrls);
        $subject = $this->createSubjectForAddUrlsOfConfiguration();
        $configuration = $this->getConfiguration(['L=0', 'L=1']);

        $firstUrls = $subject->addUrlsOfConfiguration($configuration, [
            'uid' => '5',
        ], $run);
        $urls = $subject->addUrlsOfConfiguration($configuration, [
            'uid' => '5',
        ], $run);

        self::assertSame([
            'https://example.com/?L=0' => 'https://example.com/?L=0',
            'https://example.com/?L=1' => 'https://example.com/?L=1',
        ], $run->getDownloadUrls());
        self::assertSame(2, $run->countHandledUrls());
        self::assertEquals([
            UrlListEntry::scheduled('https://example.com/?L=0', self::SCHEDULED_MINUTE),
            UrlListEntry::scheduled('https://example.com/?L=1', self::SCHEDULED_MINUTE),
        ], $firstUrls);
        self::assertEquals([
            UrlListEntry::alreadyInRun('https://example.com/?L=0'),
            UrlListEntry::alreadyInRun('https://example.com/?L=1'),
        ], $urls);
    }

    #[Test]
    public function addUrlsOfConfigurationSpreadsScheduledTimeByRequestsPerMinute(): void
    {
        $run = new CrawlRun(1_000_050, 1);

        $urls = $this->createSubjectForAddUrlsOfConfiguration()->addUrlsOfConfiguration(
            $this->getConfiguration(['L=0', 'L=1']),
            [
                'uid' => 5,
            ],
            $run
        );

        self::assertEquals([
            UrlListEntry::scheduled('https://example.com/?L=0', 1_000_020),
            UrlListEntry::scheduled('https://example.com/?L=1', 1_000_080),
        ], $urls);
        self::assertSame([], $run->getDownloadUrls());
    }

    #[Test]
    public function addUrlsOfConfigurationSkipsUrlsOfOtherProcessingInstructions(): void
    {
        $run = new CrawlRun(1_000_000, 30, mode: CrawlRunMode::CollectDownloadUrls, processingInstructions: [
            'tx_other',
        ]);

        $urls = $this->createSubjectForAddUrlsOfConfiguration()->addUrlsOfConfiguration(
            $this->getConfiguration(['L=0'], 'tx_indexedsearch_reindex'),
            [
                'uid' => 5,
            ],
            $run
        );

        self::assertSame([], $urls);
        self::assertSame(0, $run->countHandledUrls());
        self::assertSame([], $run->getDownloadUrls());
    }

    #[Test]
    public function addUrlsOfConfigurationUsesUrlsOfMatchingProcessingInstructions(): void
    {
        $run = new CrawlRun(1_000_000, 30, processingInstructions: ['tx_indexedsearch_reindex']);

        $this->createSubjectForAddUrlsOfConfiguration()->addUrlsOfConfiguration(
            $this->getConfiguration(['L=0'], 'tx_indexedsearch_reindex'),
            [
                'uid' => 5,
            ],
            $run
        );

        self::assertTrue($run->isUrlHandled('https://example.com/?L=0', '', 'tx_indexedsearch_reindex'));
    }

    #[Test]
    public function addUrlsOfConfigurationHandlesUrlOncePerUserGroupsAndProcessingInstructionFilter(): void
    {
        $run = new CrawlRun(1_000_000, 30);
        $subject = $this->createSubjectForAddUrlsOfConfiguration();
        $pageRow = [
            'uid' => 5,
        ];

        $subject->addUrlsOfConfiguration($this->getConfiguration(['L=0']), $pageRow, $run);
        $subject->addUrlsOfConfiguration($this->getConfiguration(['L=0'], '', '1,2'), $pageRow, $run);
        $subject->addUrlsOfConfiguration($this->getConfiguration(['L=0'], 'tx_indexedsearch_reindex'), $pageRow, $run);
        $subject->addUrlsOfConfiguration(
            $this->getConfiguration(['L=0'], 'tx_indexedsearch_reindex', '1,2'),
            $pageRow,
            $run
        );

        self::assertSame(4, $run->countHandledUrls());
        self::assertTrue($run->isUrlHandled('https://example.com/?L=0', '1,2', 'tx_indexedsearch_reindex'));
    }

    #[Test]
    public function addUrlsOfConfigurationSkipsQueryParametersWithoutUrl(): void
    {
        $run = new CrawlRun(1_000_000, 30, mode: CrawlRunMode::CollectDownloadUrls);

        $urls = $this->createSubjectForAddUrlsOfConfiguration()->addUrlsOfConfiguration(
            $this->getConfiguration(['none', 'L=1']),
            [
                'uid' => 5,
            ],
            $run
        );

        self::assertSame(1, $run->countHandledUrls());
        self::assertSame([
            'https://example.com/?L=1' => 'https://example.com/?L=1',
        ], $run->getDownloadUrls());
        self::assertEquals([UrlListEntry::scheduled('https://example.com/?L=1', self::SCHEDULED_MINUTE)], $urls);
    }

    #[Test]
    public function addUrlsOfConfigurationBuildsUrlsWithBaseUrlAndForceSsl(): void
    {
        $pageUrlBuilder = $this->createMock(PageUrlBuilder::class);
        $pageUrlBuilder->expects(self::exactly(2))
            ->method('buildUrl')
            ->willReturnCallback(static function (
                int $pageId,
                string $query,
                ?string $baseUrl,
                int $forceSsl
            ): UriInterface {
                self::assertSame(5, $pageId);
                self::assertSame('L=0', $query);
                return new Uri(($baseUrl ?? 'https://example.com/') . '?force_ssl=' . $forceSsl);
            });
        $subject = $this->createSubjectForAddUrlsOfConfiguration($pageUrlBuilder);
        $run = new CrawlRun(1_000_000, 30, mode: CrawlRunMode::CollectDownloadUrls);

        $subject->addUrlsOfConfiguration($this->getConfiguration(['L=0']), [
            'uid' => 5,
        ], $run);
        $configuration = $this->getConfiguration(['L=0'], additionalSettings: [
            'baseUrl' => 'https://base.example.com/',
            'force_ssl' => '1',
        ]);
        $subject->addUrlsOfConfiguration($configuration, [
            'uid' => 5,
        ], $run);

        self::assertSame([
            'https://example.com/?force_ssl=0',
            'https://base.example.com/?force_ssl=1',
        ], array_values($run->getDownloadUrls()));
    }

    #[Test]
    public function addUrlsOfConfigurationSubmitsUrlsToTheQueue(): void
    {
        $configuration = $this->getConfiguration(['L=0']);
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::once())
            ->method('hasPendingQueueEntriesForPage')
            ->with(5, $configuration->getHash())
            ->willReturn(true);
        $queueRepository->expects(self::once())->method('findPendingDuplicateQueueIds')->willReturn([]);
        $queueRepository->expects(self::once())->method('add')
            ->with(self::callback(static function (QueueEntry $queueEntry) use ($configuration): bool {
                self::assertSame(5, $queueEntry->pageId);
                self::assertSame(1_000_000, $queueEntry->scheduled);
                self::assertSame($configuration->getHash(), $queueEntry->configurationHash);
                return true;
            }))
            ->willReturn(12);
        $run = new CrawlRun(1_000_000, 30, mode: CrawlRunMode::AddToQueue, setId: 99);

        $urls = $this->createSubjectForAddUrlsOfConfiguration(queueRepository: $queueRepository)
            ->addUrlsOfConfiguration($configuration, [
                'uid' => '5',
            ], $run);

        self::assertEquals([UrlListEntry::scheduled('https://example.com/?L=0', self::SCHEDULED_MINUTE)], $urls);
        self::assertSame([], $run->getDownloadUrls());
    }

    #[Test]
    public function addUrlsOfConfigurationMarksUrlsThatAlreadyExistInTheQueue(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->method('hasPendingQueueEntriesForPage')->willReturn(true);
        $queueRepository->expects(self::once())->method('findPendingDuplicateQueueIds')->willReturn([
            [
                'qid' => 3,
            ],
        ]);
        $queueRepository->expects(self::never())->method('add');
        $run = new CrawlRun(1_000_000, 30, mode: CrawlRunMode::AddToQueue);

        $urls = $this->createSubjectForAddUrlsOfConfiguration(queueRepository: $queueRepository)
            ->addUrlsOfConfiguration($this->getConfiguration(['L=0']), [
                'uid' => 5,
            ], $run);

        self::assertEquals([UrlListEntry::alreadyInQueue('https://example.com/?L=0', self::SCHEDULED_MINUTE)], $urls);
    }

    #[Test]
    public function addUrlsOfConfigurationDoesNotMarkUrlsAsExistingIfQueueEntriesAreOnlyCollected(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->method('hasPendingQueueEntriesForPage')->willReturn(true);
        $queueRepository->expects(self::never())->method('add');
        $run = new CrawlRun(1_000_000, 30, mode: CrawlRunMode::CollectQueueEntries);

        $urls = $this->createSubjectForAddUrlsOfConfiguration(queueRepository: $queueRepository)
            ->addUrlsOfConfiguration($this->getConfiguration(['L=0']), [
                'uid' => 5,
            ], $run);

        self::assertEquals([UrlListEntry::scheduled('https://example.com/?L=0', self::SCHEDULED_MINUTE)], $urls);
        self::assertCount(1, $run->getQueueEntries());
    }

    #[Test]
    public function addUrlsOfConfigurationSkipsDuplicateCheckIfNoUnprocessedEntriesOfTheConfigurationExist(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->method('hasPendingQueueEntriesForPage')->willReturn(false);
        $queueRepository->expects(self::never())->method('findPendingDuplicateQueueIds');
        $queueRepository->expects(self::exactly(2))->method('add')->willReturn(1);
        $run = new CrawlRun(1_000_000, 30, mode: CrawlRunMode::AddToQueue);

        $this->createSubjectForAddUrlsOfConfiguration(queueRepository: $queueRepository)
            ->addUrlsOfConfiguration($this->getConfiguration(['L=0', 'L=1']), [
                'uid' => 5,
            ], $run);
    }

    #[Test]
    public function addUrlAddsQueueEntryAndDispatchesEventAndMessage(): void
    {
        $configuration = new CrawlerConfiguration([
            'key' => 'default',
            'userGroups' => '2,,1,2',
            'procInstrFilter' => 'tx_a, tx_b',
            'procInstrParams.' => [
                'key' => 'value',
            ],
        ]);
        $expectedParameters = '{"url":"https:\/\/example.com\/","feUserGroupList":"2,1",'
            . '"procInstructions":["tx_a","tx_b"],"procInstrParams":{"key":"value"}}';
        $expectedFieldArray = [
            'page_id' => 5,
            'parameters' => $expectedParameters,
            'parameters_hash' => md5($expectedParameters),
            'configuration_hash' => $configuration->getHash(),
            'scheduled' => 1_000_060,
            'exec_time' => 0,
            'set_id' => 99,
            'result_data' => '',
            'configuration' => 'default',
        ];
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::once())->method('findPendingDuplicateQueueIds')
            ->with(true, 1_000_060, 1_000_000, 5, md5($expectedParameters))
            ->willReturn([]);
        $queueRepository->expects(self::once())->method('add')->with(
            QueueEntry::fromRow($expectedFieldArray)
        )->willReturn(17);
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects(self::once())->method('dispatch')->with(
            self::callback(static function (object $event) use ($expectedFieldArray): bool {
                self::assertInstanceOf(AfterUrlAddedToQueueEvent::class, $event);
                self::assertSame('17', $event->getUid());
                self::assertSame($expectedFieldArray, $event->getFieldArray());
                return true;
            })
        )->willReturnArgument(0);
        $crawlUrlMessageDispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $crawlUrlMessageDispatcher->expects(self::once())->method('dispatch')
            ->with(new CrawlUrlMessage(17), 5, 60);
        $subject = $this->createSubjectForAddUrlsOfConfiguration(
            queueRepository: $queueRepository,
            eventDispatcher: $eventDispatcher,
            crawlUrlMessageDispatcher: $crawlUrlMessageDispatcher,
        );

        $added = $subject->addUrl(
            new CrawlRun(1_000_000, 30, setId: 99),
            5,
            'https://example.com/',
            $configuration,
            1_000_060
        );

        self::assertTrue($added);
    }

    #[Test]
    public function addUrlWithoutUserGroupsAndProcessingInstructionsChecksDuplicatesWithoutTimeslot(): void
    {
        $expectedParameters = '{"url":"https:\/\/example.com\/","procInstructions":[""]}';
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::once())->method('findPendingDuplicateQueueIds')
            ->with(false, 1_000_000, 1_000_000, 5, md5($expectedParameters))
            ->willReturn([]);
        $queueRepository->expects(self::once())->method('add')->with(self::callback(
            static fn (QueueEntry $queueEntry): bool => $queueEntry->parameters === $expectedParameters
        ))->willReturn(18);
        $crawlUrlMessageDispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $crawlUrlMessageDispatcher->expects(self::once())->method('dispatch')
            ->with(new CrawlUrlMessage(18), 5, 0);
        $subject = $this->createSubjectForAddUrlsOfConfiguration(
            queueRepository: $queueRepository,
            crawlUrlMessageDispatcher: $crawlUrlMessageDispatcher,
            enableTimeslot: false,
        );

        self::assertTrue(
            $subject->addUrl(new CrawlRun(1_000_000, 30), 5, 'https://example.com/', new CrawlerConfiguration([
                'key' => 'default',
                'userGroups' => '0',
            ]), 1_000_000)
        );
    }

    #[Test]
    public function addUrlDoesNotAddDuplicates(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->method('findPendingDuplicateQueueIds')->willReturn([
            [
                'qid' => 3,
            ],
        ]);
        $queueRepository->expects(self::never())->method('add');
        $eventDispatcher = $this->createMock(EventDispatcherInterface::class);
        $eventDispatcher->expects(self::never())->method('dispatch');
        $crawlUrlMessageDispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $crawlUrlMessageDispatcher->expects(self::never())->method('dispatch');
        $subject = $this->createSubjectForAddUrlsOfConfiguration(
            queueRepository: $queueRepository,
            eventDispatcher: $eventDispatcher,
            crawlUrlMessageDispatcher: $crawlUrlMessageDispatcher,
        );

        self::assertFalse(
            $subject->addUrl(new CrawlRun(1_000_000, 30), 5, 'https://example.com/', new CrawlerConfiguration([
                'key' => 'default',
            ]), 1_000_000)
        );
    }

    #[Test]
    public function addUrlSkipsDuplicateCheckIfRequested(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::never())->method('findPendingDuplicateQueueIds');
        $queueRepository->expects(self::once())->method('add')->willReturn(19);
        $subject = $this->createSubjectForAddUrlsOfConfiguration(queueRepository: $queueRepository);

        self::assertTrue(
            $subject->addUrl(new CrawlRun(1_000_000, 30), 5, 'https://example.com/', new CrawlerConfiguration([
                'key' => 'default',
            ]), 1_000_000, true)
        );
    }

    #[Test]
    public function addUrlOnlyCollectsQueueEntriesIfRequested(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::never())->method('findPendingDuplicateQueueIds');
        $queueRepository->expects(self::never())->method('add');
        $run = new CrawlRun(1_000_000, 30, mode: CrawlRunMode::CollectQueueEntries, setId: 99);

        $added = $this->createSubjectForAddUrlsOfConfiguration(queueRepository: $queueRepository)
            ->addUrl($run, 5, 'https://example.com/', new CrawlerConfiguration([
                'key' => 'default',
            ]), 1_000_000);

        self::assertFalse($added);
        $expectedParameters = '{"url":"https:\/\/example.com\/","procInstructions":[""]}';
        self::assertEquals([
            new QueueEntry(
                pageId: 5,
                parameters: $expectedParameters,
                parametersHash: md5($expectedParameters),
                configurationHash: (new CrawlerConfiguration([
                    'key' => 'default',
                ]))->getHash(),
                scheduled: 1_000_000,
                setId: 99,
                configuration: 'default',
            ),
        ], $run->getQueueEntries());
    }

    #[Test]
    public function addCallbackAddsQueueEntryScheduledNowAndDispatchesMessage(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::once())->method('add')->with(QueueEntry::fromRow([
            'page_id' => 0,
            'parameters' => '{"_CALLBACKOBJ":"Vendor\\\\Callback"}',
            'parameters_hash' => '',
            'configuration_hash' => '',
            'scheduled' => 1_000_000,
            'exec_time' => 0,
            'set_id' => 0,
            'result_data' => '',
            'configuration' => '',
        ]))->willReturn(21);
        $crawlUrlMessageDispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $crawlUrlMessageDispatcher->expects(self::once())->method('dispatch')
            ->with(new CrawlUrlMessage(21), 0, 0);
        $subject = $this->createSubjectForAddUrlsOfConfiguration(
            queueRepository: $queueRepository,
            crawlUrlMessageDispatcher: $crawlUrlMessageDispatcher,
        );

        self::assertSame(21, $subject->addCallback('Vendor\\Callback'));
    }

    #[Test]
    public function addCallbackAddsQueueEntryWithParametersPageSetAndScheduledTime(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::once())->method('add')->with(QueueEntry::fromRow([
            'page_id' => 5,
            'parameters' => '{"foo":"bar","_CALLBACKOBJ":"Vendor\\\\Callback"}',
            'parameters_hash' => '',
            'configuration_hash' => '',
            'scheduled' => 1_000_120,
            'exec_time' => 0,
            'set_id' => 7,
            'result_data' => '',
            'configuration' => '',
        ]))->willReturn(22);
        $crawlUrlMessageDispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $crawlUrlMessageDispatcher->expects(self::once())->method('dispatch')
            ->with(new CrawlUrlMessage(22), 5, 120);
        $subject = $this->createSubjectForAddUrlsOfConfiguration(
            queueRepository: $queueRepository,
            crawlUrlMessageDispatcher: $crawlUrlMessageDispatcher,
        );

        self::assertSame(22, $subject->addCallback('Vendor\\Callback', [
            'foo' => 'bar',
        ], 5, 1_000_120, 7));
    }

    #[Test]
    public function addUrlsOfConfigurationAddsOneSitemapCallbackForSitemapConfiguration(): void
    {
        $pageUrlBuilder = $this->createMock(PageUrlBuilder::class);
        $pageUrlBuilder->expects(self::once())->method('buildUrl')
            ->with(1, '', 'https://base.example.com/', 1)
            ->willReturn(new Uri('https://example.com/'));
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::never())->method('hasPendingQueueEntriesForPage');
        $queueRepository->expects(self::once())->method('add')->with(QueueEntry::fromRow([
            'page_id' => 1,
            'parameters' => '{"sitemapUrl":"https:\/\/example.com\/news.xml","configuration":"sitemap","pageId":1,'
                . '"setId":99,"_CALLBACKOBJ":"AOE\\\\Crawler\\\\Sitemap\\\\SitemapCallback"}',
            'parameters_hash' => '',
            'configuration_hash' => '',
            'scheduled' => 1_000_060,
            'exec_time' => 0,
            'set_id' => 99,
            'result_data' => '',
            'configuration' => '',
        ]))->willReturn(23);
        $crawlUrlMessageDispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $crawlUrlMessageDispatcher->expects(self::once())->method('dispatch')
            ->with(new CrawlUrlMessage(23), 1, 60);
        $run = new CrawlRun(1_000_060, 30, CrawlRunMode::AddToQueue, setId: 99);

        $urls = $this->createSubjectForAddUrlsOfConfiguration(
            queueRepository: $queueRepository,
            crawlUrlMessageDispatcher: $crawlUrlMessageDispatcher,
            sitemapUrlBuilder: $this->createSitemapUrlBuilder(pageUrlBuilder: $pageUrlBuilder),
        )->addUrlsOfConfiguration($this->getSitemapConfiguration('/news.xml', [
            'baseUrl' => 'https://base.example.com/',
            'force_ssl' => 1,
        ]), [
            'uid' => '1',
        ], $run);

        self::assertEquals([UrlListEntry::sitemap('https://example.com/news.xml', 1_000_020)], $urls);
        self::assertTrue($run->isUrlHandled('https://example.com/news.xml'));
    }

    #[Test]
    public function addUrlsOfConfigurationAddsSitemapOnlyOncePerRun(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::once())->method('add')->willReturn(24);
        $subject = $this->createSubjectForAddUrlsOfConfiguration(queueRepository: $queueRepository);
        $run = new CrawlRun(1_000_000, 30, CrawlRunMode::AddToQueue);

        $subject->addUrlsOfConfiguration($this->getSitemapConfiguration(), [
            'uid' => 1,
        ], $run);
        $urls = $subject->addUrlsOfConfiguration($this->getSitemapConfiguration(), [
            'uid' => 1,
        ], $run);

        self::assertEquals([UrlListEntry::alreadyInRun('https://example.com/sitemap.xml')], $urls);
    }

    #[Test]
    public function addUrlsOfConfigurationOnlyListsSitemapIfNoQueueEntriesAreCreated(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::never())->method('add');
        $run = new CrawlRun(1_000_000, 30, CrawlRunMode::CollectDownloadUrls);

        $urls = $this->createSubjectForAddUrlsOfConfiguration(queueRepository: $queueRepository)
            ->addUrlsOfConfiguration($this->getSitemapConfiguration(), [
                'uid' => 1,
            ], $run);

        self::assertEquals([UrlListEntry::sitemap('https://example.com/sitemap.xml', 999_960)], $urls);
        self::assertSame([], $run->getDownloadUrls());
        self::assertSame([], $run->getQueueEntries());
    }

    #[Test]
    public function addUrlsOfConfigurationCollectsSitemapCallbackIfQueueEntriesAreOnlyCollected(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::never())->method('add');
        $run = new CrawlRun(1_000_000, 30, CrawlRunMode::CollectQueueEntries, setId: 99);

        $this->createSubjectForAddUrlsOfConfiguration(queueRepository: $queueRepository)
            ->addUrlsOfConfiguration($this->getSitemapConfiguration(), [
                'uid' => 3,
            ], $run);

        self::assertEquals([
            new QueueEntry(
                pageId: 3,
                parameters: '{"sitemapUrl":"https:\/\/example.com\/sitemap.xml","configuration":"sitemap","pageId":3,'
                    . '"setId":99,"_CALLBACKOBJ":"AOE\\\\Crawler\\\\Sitemap\\\\SitemapCallback"}',
                scheduled: 1_000_000,
                setId: 99,
                configuration: 'sitemap',
            ),
        ], $run->getQueueEntries());
    }

    #[Test]
    public function addUrlsOfConfigurationListsNothingIfNoSitemapUrlCanBeBuilt(): void
    {
        $run = new CrawlRun(1_000_000, 30, CrawlRunMode::AddToQueue);

        $urls = $this->createSubjectForAddUrlsOfConfiguration(
            sitemapUrlBuilder: $this->createSitemapUrlBuilder(new Uri('/')),
        )->addUrlsOfConfiguration($this->getSitemapConfiguration(), [
            'uid' => 1,
        ], $run);

        self::assertSame([], $urls);
        self::assertSame(0, $run->countHandledUrls());
    }

    #[Test]
    public function addUrlsOfConfigurationSkipsSitemapConfigurationOfOtherProcessingInstructions(): void
    {
        $pageUrlBuilder = $this->createMock(PageUrlBuilder::class);
        $pageUrlBuilder->expects(self::never())->method('buildUrl');
        $run = new CrawlRun(1_000_000, 30, CrawlRunMode::AddToQueue, processingInstructions: ['tx_b']);

        $urls = $this->createSubjectForAddUrlsOfConfiguration(
            sitemapUrlBuilder: $this->createSitemapUrlBuilder(pageUrlBuilder: $pageUrlBuilder),
        )->addUrlsOfConfiguration($this->getSitemapConfiguration('', [
            'procInstrFilter' => 'tx_a',
        ]), [
            'uid' => 1,
        ], $run);

        self::assertSame([], $urls);
    }

    #[Test]
    public function addUrlDispatchesMessageWithGivenPriority(): void
    {
        $queueRepository = $this->createStub(QueueRepository::class);
        $queueRepository->method('findPendingDuplicateQueueIds')->willReturn([]);
        $queueRepository->method('add')->willReturn(25);
        $crawlUrlMessageDispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $crawlUrlMessageDispatcher->expects(self::once())->method('dispatch')
            ->with(new CrawlUrlMessage(25), 5, 0, CrawlPriority::High);

        $this->createSubjectForAddUrlsOfConfiguration(
            queueRepository: $queueRepository,
            crawlUrlMessageDispatcher: $crawlUrlMessageDispatcher,
        )->addUrl(
            new CrawlRun(1_000_000, 30, CrawlRunMode::AddToQueue),
            5,
            'https://example.com/',
            $this->getConfiguration([]),
            1_000_000,
            priority: CrawlPriority::High
        );
    }

    private function createSubjectForAddUrlsOfConfiguration(
        ?PageUrlBuilder $pageUrlBuilder = null,
        ?QueueRepository $queueRepository = null,
        ?EventDispatcherInterface $eventDispatcher = null,
        ?CrawlUrlMessageDispatcher $crawlUrlMessageDispatcher = null,
        bool $enableTimeslot = true,
        ?SitemapUrlBuilder $sitemapUrlBuilder = null,
    ): QueueEntryWriter {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] = 'Y-m-d';
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['hhmm'] = 'H:i';

        if (!$pageUrlBuilder instanceof PageUrlBuilder) {
            $pageUrlBuilder = $this->createStub(PageUrlBuilder::class);
            $pageUrlBuilder->method('buildUrl')->willReturnCallback(
                static fn (int $pageId, string $query): ?UriInterface => $query === 'none'
                    ? null
                    : new Uri('https://example.com/?' . $query)
            );
        }

        $extensionConfigurationProvider = $this->createStub(ExtensionConfigurationProvider::class);
        $extensionConfigurationProvider->method('getExtensionSettings')->willReturn(
            new ExtensionSettings(enableTimeslot: $enableTimeslot)
        );

        return new QueueEntryWriter(
            $queueRepository ?? $this->createStub(QueueRepository::class),
            $eventDispatcher ?? $this->createStub(EventDispatcherInterface::class),
            $pageUrlBuilder,
            $crawlUrlMessageDispatcher ?? $this->createStub(CrawlUrlMessageDispatcher::class),
            $extensionConfigurationProvider,
            new FrozenClock(1_000_000),
            $sitemapUrlBuilder ?? $this->createSitemapUrlBuilder(),
        );
    }

    /**
     * A sitemap URL builder for pages without site, whose root page has the given URL
     */
    private function createSitemapUrlBuilder(
        ?UriInterface $rootPageUrl = null,
        ?PageUrlBuilder $pageUrlBuilder = null
    ): SitemapUrlBuilder {
        if (!$pageUrlBuilder instanceof PageUrlBuilder) {
            $pageUrlBuilder = $this->createStub(PageUrlBuilder::class);
            $pageUrlBuilder->method('buildUrl')->willReturn($rootPageUrl ?? new Uri('https://example.com/'));
        }
        $siteMatcher = $this->createStub(SiteMatcher::class);
        $siteMatcher->method('matchByPageId')->willReturn(new NullSite());
        return new SitemapUrlBuilder($pageUrlBuilder, $siteMatcher);
    }

    private function getSitemapConfiguration(
        string $sitemapUrl = '',
        array $additionalSettings = []
    ): CrawlerConfiguration {
        return new CrawlerConfiguration([
            'key' => 'sitemap',
            'sitemapUrl' => $sitemapUrl,
            ...$additionalSettings,
        ], queryStrings: ['?id=1']);
    }

    private function getConfiguration(
        array $urls,
        string $procInstrFilter = '',
        ?string $userGroups = null,
        array $additionalSettings = []
    ): CrawlerConfiguration {
        $settings = [
            'key' => 'default',
            ...$additionalSettings,
        ];
        if ($procInstrFilter !== '') {
            $settings['procInstrFilter'] = $procInstrFilter;
        }
        if ($userGroups !== null) {
            $settings['userGroups'] = $userGroups;
        }
        return new CrawlerConfiguration($settings, queryStrings: $urls);
    }
}
