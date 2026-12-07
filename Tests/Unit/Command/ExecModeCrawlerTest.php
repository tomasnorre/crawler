<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Command;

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

use AOE\Crawler\Command\ExecModeCrawler;
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Queue\Handler\CrawlUrlHandler;
use AOE\Crawler\Queue\QueueExecutor;
use AOE\Crawler\Service\PageSkipReasonResolver;
use AOE\Crawler\Tests\Unit\FrozenClock;
use AOE\Crawler\Value\CrawlResult;
use AOE\Crawler\Value\QueueEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\BufferedOutput;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Crawls with the real CrawlUrlHandler, whose dependencies are test doubles. The output is decorated, so the tests
 * also see the styles of the output and the redrawing of the progress bar.
 */
#[CoversClass(ExecModeCrawler::class)]
final class ExecModeCrawlerTest extends UnitTestCase
{
    /**
     * Moves the cursor to the start of the line and clears it, written when the progress bar is redrawn or cleared
     */
    private const CLEAR_LINE = "\e[1G\e[2K";

    private QueueRepository&MockObject $queueRepository;

    private QueueExecutor&MockObject $queueExecutor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->queueRepository = $this->createMock(QueueRepository::class);
        $this->queueExecutor = $this->createMock(QueueExecutor::class);
    }

    #[Test]
    public function crawlCrawlsEachEntryAndShowsItsResultBelowTheProgressBar(): void
    {
        $this->queueRepository->expects(self::exactly(2))->method('add')->willReturnOnConsecutiveCalls(101, 102);
        $this->queueRepository->method('findPendingQueueEntry')->willReturnCallback(
            static fn (int $queueId): QueueEntry => new QueueEntry(qid: $queueId, pageId: 2)
        );
        $this->queueExecutor->expects(self::exactly(2))
            ->method('executeQueueEntry')
            ->willReturnOnConsecutiveCalls(
                CrawlResult::fromContent([
                    'log' => ['First line', 'Second line'],
                ]),
                CrawlResult::fromContent([
                    'vars' => [],
                ]),
            );

        $output = $this->crawl([
            [
                'url' => 'https://example.com/first',
            ],
            [
                'url' => 'https://example.com/second',
            ],
        ]);

        // Each entry clears the progress bar, shows its URL, redraws the progress bar, clears it again for the
        // result and redraws it after the result
        self::assertMatchesRegularExpression(
            $this->getCrawledEntryPattern(
                'https://example.com/first',
                'OK: ' . chr(9) . chr(9) . 'First line' . PHP_EOL . chr(9) . chr(9) . 'Second line',
                ' 0/2 \[[>=-]+\]   0%'
            ),
            $output
        );
        self::assertMatchesRegularExpression(
            $this->getCrawledEntryPattern('https://example.com/second', 'OK: ', ' 1/2 \[[>=-]+\]  50%'),
            $output
        );
        self::assertStringEndsWith(' 100%' . PHP_EOL, $output);
    }

    #[Test]
    #[DataProvider('processingInstructionsDataProvider')]
    public function crawlShowsTheProcessingInstructionsOfTheUrl(
        array $processingInstructions,
        string $expectedSuffix
    ): void {
        $this->givenCrawlResult(CrawlResult::fromContent([]));

        $output = $this->crawl([
            [
                'url' => 'https://example.com/',
                'procInstructions' => $processingInstructions,
            ],
        ]);

        self::assertStringContainsString(
            self::CLEAR_LINE . $this->format('<info>https://example.com/' . $expectedSuffix . ' => </info>') . PHP_EOL,
            $output
        );
    }

    public static function processingInstructionsDataProvider(): iterable
    {
        yield 'none' => [[], ''];
        yield 'empty' => [[''], ''];
        yield 'one' => [['tx_indexedsearch_reindex'], ' (tx_indexedsearch_reindex)'];
        yield 'two' => [['tx_indexedsearch_reindex', 'tx_other'], ' (tx_indexedsearch_reindex,tx_other)'];
    }

    #[Test]
    #[DataProvider('invalidCrawlResultDataProvider')]
    public function crawlShowsInvalidCrawlResults(CrawlResult $result, string $expectedOutput): void
    {
        $this->givenCrawlResult($result);

        $output = $this->crawl([
            [
                'url' => 'https://example.com/',
            ],
        ]);

        self::assertStringContainsString(
            self::CLEAR_LINE . $this->format(
                '<error>Error checking Crawler Result:  ' . $expectedOutput . '...' . PHP_EOL . '</error>' . PHP_EOL
            ) . PHP_EOL,
            $output
        );
        self::assertStringNotContainsString('OK:', $output);
    }

    #[Test]
    public function crawlShowsErrorIfQueueEntryIsNotCrawled(): void
    {
        $this->queueRepository->expects(self::once())->method('add')->willReturn(1);
        // The entry is gone or already crawled, the handler returns no result
        $this->queueRepository->method('findPendingQueueEntry')->willReturn(null);
        $this->queueExecutor->expects(self::never())->method('executeQueueEntry');

        $output = $this->crawl([
            [
                'url' => 'https://example.com/',
            ],
        ]);

        self::assertStringContainsString(
            $this->format('<error>Error checking Crawler Result:  null...' . PHP_EOL . '</error>' . PHP_EOL),
            $output
        );
    }

    public static function invalidCrawlResultDataProvider(): iterable
    {
        yield 'HTML content' => [
            CrawlResult::fromContent('<html><body><p>Fatal' . chr(10) . '   error</p></body></html>'),
            'Fatal error',
        ];
        yield 'no content' => [CrawlResult::fromContent(null), 'null'];
        yield 'false' => [CrawlResult::fromContent(false), 'false'];
        yield 'scalar return value of a callback' => [CrawlResult::fromContent(42), '42'];
        yield 'object return value of a callback' => [
            CrawlResult::fromContent((object) [
                'greeting' => 'Hi',
            ]),
            '{"greeting":"Hi"}',
        ];
        yield 'long content is shortened' => [
            CrawlResult::fromContent(str_repeat('a', 30001)),
            str_repeat('a', 30000),
        ];
    }

    #[Test]
    public function crawlSkipsQueueEntriesWithoutParameters(): void
    {
        // Only the second entry is crawled
        $this->givenCrawlResult(CrawlResult::fromContent([]), 1);

        $output = $this->crawl([
            false,
            [
                'url' => 'https://example.com/',
            ],
        ]);

        self::assertSame(1, substr_count($output, ' => '));
        self::assertStringContainsString($this->format('<info>https://example.com/ => </info>'), $output);
    }

    /**
     * Each queue entry is added to the queue as entry 1 and crawled with the given result
     */
    private function givenCrawlResult(CrawlResult $result, int $numberOfEntries = 1): void
    {
        $this->queueRepository->expects(self::exactly($numberOfEntries))->method('add')->willReturn(1);
        $this->queueRepository->method('findPendingQueueEntry')->willReturn(new QueueEntry(qid: 1, pageId: 2));
        $this->queueExecutor->method('executeQueueEntry')->willReturn($result);
    }

    /**
     * @param list<array|false> $parameters The parameters of each queue entry
     */
    private function crawl(array $parameters): string
    {
        $queueEntries = [];
        foreach ($parameters as $entryParameters) {
            $queueEntries[] = new QueueEntry(parameters: (string) json_encode($entryParameters));
        }

        $output = new BufferedOutput(decorated: true);
        $this->createSubject()->crawl($output, $queueEntries);
        return $output->fetch();
    }

    private function createSubject(): ExecModeCrawler
    {
        $clock = new FrozenClock('2026-11-27 10:00:00');
        $pageSkipReasonResolver = $this->createStub(PageSkipReasonResolver::class);
        $pageSkipReasonResolver->method('getExclusionReason')->willReturn(null);
        $eventDispatcher = $this->createStub(EventDispatcherInterface::class);
        $eventDispatcher->method('dispatch')->willReturnArgument(0);

        return new ExecModeCrawler(
            $this->queueRepository,
            new CrawlUrlHandler(
                $this->queueRepository,
                $this->queueExecutor,
                $eventDispatcher,
                $clock,
                $pageSkipReasonResolver
            ),
        );
    }

    private function getCrawledEntryPattern(string $url, string $result, string $progressBarPattern): string
    {
        return '~' . preg_quote(self::CLEAR_LINE . $this->format('<info>' . $url . ' => </info>') . PHP_EOL, '~')
            . preg_quote(self::CLEAR_LINE, '~') . $progressBarPattern
            . preg_quote(self::CLEAR_LINE . $this->format('<info>' . $result . '</info>' . PHP_EOL) . PHP_EOL, '~')
            . preg_quote(self::CLEAR_LINE, '~') . $progressBarPattern . '~';
    }

    /**
     * Formats a message like the decorated output of the command
     */
    private function format(string $message): string
    {
        return (string) (new OutputFormatter(true))->format($message);
    }
}
