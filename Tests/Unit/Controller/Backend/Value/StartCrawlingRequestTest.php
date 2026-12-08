<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Controller\Backend\Value;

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

use AOE\Crawler\Controller\Backend\Value\StartCrawlingRequest;
use AOE\Crawler\Queue\CrawlRunMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(StartCrawlingRequest::class)]
final class StartCrawlingRequestTest extends UnitTestCase
{
    #[Test]
    public function hasDefaultsForAnEmptyRequest(): void
    {
        self::assertEquals(new StartCrawlingRequest(), StartCrawlingRequest::fromRequest(new ServerRequest()));
    }

    #[Test]
    public function readsTheValuesOfTheForm(): void
    {
        $request = (new ServerRequest())->withQueryParams([
            'id' => '5',
        ])->withParsedBody([
            'configurationSelection' => ['default', 'news'],
            'crawlingDepth' => '2',
            'tstamp' => 'midnight',
            '_crawl' => '1',
            '_download' => '1',
        ]);

        self::assertEquals(new StartCrawlingRequest(
            pageUid: 5,
            configurationSelection: ['default', 'news'],
            crawlingDepth: 2,
            scheduledTime: 'midnight',
            isCrawlRequested: true,
            isDownloadRequested: true,
        ), StartCrawlingRequest::fromRequest($request));
    }

    #[Test]
    public function readsThePageUidOnlyFromTheQueryParameters(): void
    {
        $request = (new ServerRequest())->withParsedBody([
            'id' => '6',
        ]);

        self::assertSame(-1, StartCrawlingRequest::fromRequest($request)->pageUid);
    }

    #[Test]
    public function readsOnlyTheConfigurationNamesThatAreStrings(): void
    {
        $request = (new ServerRequest())->withParsedBody([
            'configurationSelection' => [
                3 => 'default',
                'nested' => ['news'],
                7 => 'news',
            ],
        ]);

        self::assertSame(['default', 'news'], StartCrawlingRequest::fromRequest($request)->configurationSelection);
    }

    /**
     * @param list<string> $configurationSelection
     */
    #[DataProvider('configurationSelectionDataProvider')]
    #[Test]
    public function isConfigurationSelectedChecksTheSelection(array $configurationSelection, bool $expected): void
    {
        $startCrawlingRequest = new StartCrawlingRequest(configurationSelection: $configurationSelection);

        self::assertSame($expected, $startCrawlingRequest->isConfigurationSelected());
    }

    public static function configurationSelectionDataProvider(): iterable
    {
        yield 'Nothing selected' => [[], false];
        yield 'Only an empty value selected' => [[''], false];
        yield 'One configuration selected' => [['default'], true];
        yield 'Two configurations selected' => [['default', 'news'], true];
        yield 'An empty value and a configuration selected' => [['', 'default'], true];
    }

    #[DataProvider('crawlRunModeDataProvider')]
    #[Test]
    public function getCrawlRunModeAddsToTheQueueBeforeADownload(
        bool $isCrawlRequested,
        bool $isDownloadRequested,
        CrawlRunMode $expected
    ): void {
        $startCrawlingRequest = new StartCrawlingRequest(
            isCrawlRequested: $isCrawlRequested,
            isDownloadRequested: $isDownloadRequested,
        );

        self::assertSame($expected, $startCrawlingRequest->getCrawlRunMode());
    }

    public static function crawlRunModeDataProvider(): iterable
    {
        yield 'Neither crawling nor a download' => [false, false, CrawlRunMode::ListUrls];
        yield 'Crawling' => [true, false, CrawlRunMode::AddToQueue];
        yield 'A download' => [false, true, CrawlRunMode::CollectDownloadUrls];
        yield 'Crawling and a download' => [true, true, CrawlRunMode::AddToQueue];
    }

    #[DataProvider('queueRowsRenderedDataProvider')]
    #[Test]
    public function areQueueRowsRenderedOnlyIfNeitherCrawlingNorADownloadIsRequested(
        bool $isCrawlRequested,
        bool $isDownloadRequested,
        bool $expected
    ): void {
        $startCrawlingRequest = new StartCrawlingRequest(
            isCrawlRequested: $isCrawlRequested,
            isDownloadRequested: $isDownloadRequested,
        );

        self::assertSame($expected, $startCrawlingRequest->areQueueRowsRendered());
    }

    public static function queueRowsRenderedDataProvider(): iterable
    {
        yield 'Neither crawling nor a download' => [false, false, true];
        yield 'Crawling' => [true, false, false];
        yield 'A download' => [false, true, false];
        yield 'Crawling and a download' => [true, true, false];
    }
}
