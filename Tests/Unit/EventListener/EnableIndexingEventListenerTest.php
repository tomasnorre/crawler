<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\EventListener;

/*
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

use AOE\Crawler\EventListener\EnableIndexingEventListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\IndexedSearch\Event\EnableIndexingEvent;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(EnableIndexingEventListener::class)]
class EnableIndexingEventListenerTest extends UnitTestCase
{
    #[Test]
    #[DataProvider('crawlerAttributeDataProvider')]
    public function enablesIndexingOnlyForCrawlerRequestsWithForceIndexing(
        mixed $crawlerAttribute,
        bool $expected
    ): void {
        $request = new ServerRequest('https://example.com/');
        if ($crawlerAttribute !== null) {
            $request = $request->withAttribute('tx_crawler', $crawlerAttribute);
        }
        $event = new EnableIndexingEvent($request);

        (new EnableIndexingEventListener())($event);

        self::assertSame($expected, $event->isIndexingEnabled());
    }

    public static function crawlerAttributeDataProvider(): iterable
    {
        yield 'no crawler request' => [null, false];
        yield 'crawler attribute is not an array' => ['forceIndexing', false];
        yield 'crawler request without forceIndexing' => [[], false];
        yield 'crawler request with forceIndexing false' => [[
            'forceIndexing' => false,
        ], false];
        yield 'crawler request with forceIndexing true' => [[
            'forceIndexing' => true,
        ], true];
    }
}
