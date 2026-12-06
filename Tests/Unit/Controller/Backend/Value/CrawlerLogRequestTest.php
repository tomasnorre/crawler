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

use AOE\Crawler\Controller\Backend\Value\CrawlerLogRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(CrawlerLogRequest::class)]
final class CrawlerLogRequestTest extends UnitTestCase
{
    #[Test]
    public function hasDefaultsForAnEmptyRequest(): void
    {
        self::assertEquals(new CrawlerLogRequest(), CrawlerLogRequest::fromRequest(new ServerRequest()));
    }

    #[Test]
    public function readsTheValuesFromTheQueryParameters(): void
    {
        $request = (new ServerRequest())->withQueryParams([
            'id' => '5',
            'setID' => '123',
            'qid_details' => '12',
            'qid_read' => '42',
            'displayLog' => 'finished',
            'itemsPerPage' => '50',
            'ShowResultLog' => '1',
            'ShowFeVars' => '1',
            'logDepth' => '2',
            '_csv' => '1',
        ]);

        self::assertEquals(new CrawlerLogRequest(
            pageUid: 5,
            setId: 123,
            queueIdToShow: 12,
            queueIdToRecrawl: 42,
            logDisplay: 'finished',
            itemsPerPage: 50,
            showResultLog: true,
            showFeVars: true,
            logDepth: 2,
            isCsvExportRequested: true,
        ), CrawlerLogRequest::fromRequest($request));
    }

    #[Test]
    public function prefersThePageUidOfTheQueryParameters(): void
    {
        $request = (new ServerRequest())->withQueryParams([
            'id' => '5',
        ])->withParsedBody([
            'id' => '6',
        ]);

        self::assertSame(5, CrawlerLogRequest::fromRequest($request)->pageUid);
    }

    /**
     * The set id is handed on to the links of the log filters, so changing a filter keeps the selected set.
     */
    #[DataProvider('setIdDataProvider')]
    #[Test]
    public function readsTheSetId(ServerRequest $request, int $expectedSetId): void
    {
        self::assertSame($expectedSetId, CrawlerLogRequest::fromRequest($request)->setId);
    }

    public static function setIdDataProvider(): iterable
    {
        yield 'Set id in the query parameters' => [
            'request' => (new ServerRequest())->withQueryParams([
                'setID' => 123,
            ]),
            'expectedSetId' => 123,
        ];
        yield 'Set id in the parsed body' => [
            'request' => (new ServerRequest())->withParsedBody([
                'setID' => 456,
            ]),
            'expectedSetId' => 456,
        ];
        yield 'No set id' => [
            'request' => new ServerRequest(),
            'expectedSetId' => 0,
        ];
    }

    #[DataProvider('queueIdToShowDataProvider')]
    #[Test]
    public function readsTheQueueIdToShow(ServerRequest $request, ?int $expectedQueueId): void
    {
        self::assertSame($expectedQueueId, CrawlerLogRequest::fromRequest($request)->queueIdToShow);
    }

    public static function queueIdToShowDataProvider(): iterable
    {
        yield 'Parsed body wins over the query parameters' => [
            'request' => (new ServerRequest())->withQueryParams([
                'qid_details' => '12',
            ])->withParsedBody([
                'qid_details' => '13',
            ]),
            'expectedQueueId' => 13,
        ];
        yield 'Parsed body is an object' => [
            'request' => (new ServerRequest())->withQueryParams([
                'qid_details' => '12',
            ])->withParsedBody(new \stdClass()),
            'expectedQueueId' => 12,
        ];
        yield 'Zero is no queue id' => [
            'request' => (new ServerRequest())->withQueryParams([
                'qid_details' => '0',
            ]),
            'expectedQueueId' => null,
        ];
        yield 'Negative values are no queue id' => [
            'request' => (new ServerRequest())->withQueryParams([
                'qid_details' => '-3',
            ]),
            'expectedQueueId' => null,
        ];
        yield 'Values that are not numeric are no queue id' => [
            'request' => (new ServerRequest())->withQueryParams([
                'qid_details' => '12abc',
            ]),
            'expectedQueueId' => null,
        ];
    }

    #[Test]
    public function hasNoQueueIdToRecrawlForZero(): void
    {
        $request = (new ServerRequest())->withQueryParams([
            'qid_read' => '0',
        ]);

        self::assertNull(CrawlerLogRequest::fromRequest($request)->queueIdToRecrawl);
    }

    /**
     * Flushing the queue keeps the log display, unless all entries are flushed. The "Flush" button wins.
     */
    #[DataProvider('flushDataProvider')]
    #[Test]
    public function readsTheFlushButtons(array $parsedBody, bool $expectedFlush, string $expectedLogDisplay): void
    {
        $request = (new ServerRequest())->withQueryParams([
            'displayLog' => 'pending',
        ])->withParsedBody($parsedBody);

        $logRequest = CrawlerLogRequest::fromRequest($request);

        self::assertSame($expectedFlush, $logRequest->isFlushRequested);
        self::assertSame($expectedLogDisplay, $logRequest->logDisplay);
    }

    public static function flushDataProvider(): iterable
    {
        yield 'No flush' => [[], false, 'pending'];
        yield 'Flush button not pressed' => [[
            '_flush' => '0',
            '_flush_all' => '',
        ], false, 'pending'];
        yield 'Flush' => [[
            '_flush' => '1',
        ], true, 'pending'];
        yield 'Flush all' => [[
            '_flush_all' => '1',
        ], true, 'all'];
        yield 'Flush and flush all' => [[
            '_flush' => '1',
            '_flush_all' => '1',
        ], true, 'pending'];
    }

    #[Test]
    public function readsTheFlushButtonsOnlyFromTheParsedBody(): void
    {
        $request = (new ServerRequest())->withQueryParams([
            'displayLog' => 'pending',
            '_flush' => '1',
            '_flush_all' => '1',
        ]);

        $logRequest = CrawlerLogRequest::fromRequest($request);

        self::assertFalse($logRequest->isFlushRequested);
        self::assertSame('pending', $logRequest->logDisplay);
    }
}
