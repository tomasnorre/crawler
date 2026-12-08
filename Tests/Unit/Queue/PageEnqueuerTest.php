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
use AOE\Crawler\Queue\CrawlUrlMessageDispatcher;
use AOE\Crawler\Queue\PageEnqueuer;
use AOE\Crawler\Queue\QueueEntryWriter;
use AOE\Crawler\Service\ExcludeStringExpander;
use AOE\Crawler\Service\PageConfigurationResolver;
use AOE\Crawler\Service\PageUrlBuilder;
use AOE\Crawler\Tests\Unit\FrozenClock;
use AOE\Crawler\Value\CrawlerConfiguration;
use AOE\Crawler\Value\QueueEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(PageEnqueuer::class)]
class PageEnqueuerTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']);
        parent::tearDown();
    }

    #[Test]
    public function enqueueAddsUrlsOfAllConfigurationsOfPage(): void
    {
        $addedEntries = [];
        $this->createSubject($addedEntries, 3)->enqueue(5, 1_000_060);

        self::assertSame(['default', 'indexing', 'other'], array_column($addedEntries, 'configuration'));
        self::assertSame([1_000_060, 1_000_060, 1_000_060], array_column($addedEntries, 'scheduled'));
        self::assertSame([5, 5, 5], array_column($addedEntries, 'page_id'));
        self::assertCount(1, array_unique(array_column($addedEntries, 'set_id')));
    }

    #[Test]
    public function enqueueAddsAllConfigurationsIfProcessingInstructionsAreRegistered(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['procInstructions'] = [
            'indexed_search' => [
                'key' => 'tx_indexedsearch_reindex',
                'value' => 'Re-indexing',
            ],
        ];

        $addedEntries = [];
        $this->createSubject($addedEntries, 3)->enqueue(5);

        self::assertSame(['default', 'indexing', 'other'], array_column($addedEntries, 'configuration'));
        self::assertSame(
            ['[""]', '["tx_indexedsearch_reindex"]', '["tx_other"]'],
            array_map(
                static fn (array $entry): string => json_encode(
                    json_decode($entry['parameters'], true)['procInstructions']
                ),
                $addedEntries
            )
        );
        self::assertSame([0, 0, 0], array_column($addedEntries, 'scheduled'));
    }

    #[Test]
    public function enqueueUsesTheSameSetIdForEachCall(): void
    {
        $addedEntries = [];
        $subject = $this->createSubject($addedEntries, 6, 2);
        $subject->enqueue(5);
        $subject->enqueue(5);

        self::assertCount(1, array_unique(array_column($addedEntries, 'set_id')));
    }

    #[Test]
    public function enqueueSkipsConfigurationsThatExcludeThePage(): void
    {
        $addedEntries = [];
        $this->createSubject($addedEntries, 2, excludeOfIndexingConfiguration: '3,5')->enqueue(5);

        self::assertSame(['default', 'other'], array_column($addedEntries, 'configuration'));
    }

    private function createSubject(
        array &$addedEntries,
        int $expectedEntries,
        int $expectedCalls = 1,
        string $excludeOfIndexingConfiguration = '',
    ): PageEnqueuer {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] = 'Y-m-d';
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['hhmm'] = 'H:i';
        $pageRow = [
            'uid' => 5,
            'title' => 'Page',
        ];
        $pageRepository = $this->createMock(PageRepository::class);
        $pageRepository->expects(self::exactly($expectedCalls))->method('getPage')->with(5, true)->willReturn($pageRow);
        $pageConfigurationResolver = $this->createMock(PageConfigurationResolver::class);
        $pageConfigurationResolver->expects(self::exactly($expectedCalls))->method('getConfigurationsForPageRow')
            ->with($pageRow)
            ->willReturn([
                'default' => $this->getConfiguration('default', ''),
                'indexing' => $this->getConfiguration(
                    'indexing',
                    'tx_indexedsearch_reindex',
                    $excludeOfIndexingConfiguration
                ),
                'other' => $this->getConfiguration('other', 'tx_other'),
            ]);

        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->method('findPendingDuplicateQueueIds')->willReturn([]);
        $queueRepository->expects(self::exactly($expectedEntries))->method('add')->willReturnCallback(
            static function (QueueEntry $queueEntry) use (&$addedEntries): int {
                $addedEntries[] = $queueEntry->toFieldArray();
                return count($addedEntries);
            }
        );

        return new PageEnqueuer(
            $this->createQueueEntryWriter($queueRepository),
            $pageConfigurationResolver,
            $pageRepository,
            new ExcludeStringExpander(),
        );
    }

    private function getConfiguration(string $key, string $procInstrFilter, string $exclude = ''): CrawlerConfiguration
    {
        return new CrawlerConfiguration(
            settings: [
                'key' => $key,
                'procInstrFilter' => $procInstrFilter,
                'exclude' => $exclude,
            ],
            queryStrings: ['?id=5&config=' . $key],
        );
    }

    private function createQueueEntryWriter(QueueRepository $queueRepository): QueueEntryWriter
    {
        $pageUrlBuilder = $this->createStub(PageUrlBuilder::class);
        $pageUrlBuilder->method('buildUrl')->willReturnCallback(
            static fn (int $pageId, string $query): Uri => new Uri('https://example.com/' . $query)
        );
        $extensionConfigurationProvider = $this->createStub(ExtensionConfigurationProvider::class);
        $extensionConfigurationProvider->method('getExtensionSettings')->willReturn(
            new ExtensionSettings(enableTimeslot: true)
        );

        return new QueueEntryWriter(
            $queueRepository,
            $this->createStub(EventDispatcherInterface::class),
            $pageUrlBuilder,
            $this->createStub(CrawlUrlMessageDispatcher::class),
            $extensionConfigurationProvider,
            new FrozenClock(1_000_000),
        );
    }
}
