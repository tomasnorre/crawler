<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Sitemap;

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

use AOE\Crawler\Queue\CrawlPriority;
use AOE\Crawler\Sitemap\SitemapEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(SitemapEntry::class)]
final class SitemapEntryTest extends UnitTestCase
{
    #[DataProvider('crawlPriorityDataProvider')]
    #[Test]
    public function getCrawlPriorityMapsSitemapPriority(?float $priority, ?CrawlPriority $expected): void
    {
        self::assertSame($expected, (new SitemapEntry('https://example.com/', $priority))->getCrawlPriority());
    }

    public static function crawlPriorityDataProvider(): iterable
    {
        yield 'No priority uses the priority of the page' => [null, null];
        yield 'High priority' => [0.8, CrawlPriority::High];
        yield 'Default priority' => [0.5, CrawlPriority::Normal];
        yield 'Low priority' => [0.0, CrawlPriority::Low];
    }
}
