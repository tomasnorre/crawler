<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Value;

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

use AOE\Crawler\Value\UrlListEntry;
use AOE\Crawler\Value\UrlListEntryStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(UrlListEntry::class)]
final class UrlListEntryTest extends UnitTestCase
{
    #[Test]
    public function scheduledUrlIsNeitherInTheQueueNorInTheRun(): void
    {
        $urlListEntry = UrlListEntry::scheduled('https://example.com/', 120);

        self::assertSame('https://example.com/', $urlListEntry->url);
        self::assertSame(UrlListEntryStatus::Scheduled, $urlListEntry->status);
        self::assertSame(120, $urlListEntry->scheduledTime);
        self::assertFalse($urlListEntry->isAlreadyInQueue());
        self::assertFalse($urlListEntry->isAlreadyInRun());
        self::assertFalse($urlListEntry->isSitemap());
    }

    #[Test]
    public function sitemapIsScheduledLikeAUrl(): void
    {
        $urlListEntry = UrlListEntry::sitemap('https://example.com/sitemap.xml', 120);

        self::assertSame('https://example.com/sitemap.xml', $urlListEntry->url);
        self::assertSame(UrlListEntryStatus::Sitemap, $urlListEntry->status);
        self::assertSame(120, $urlListEntry->scheduledTime);
        self::assertTrue($urlListEntry->isSitemap());
        self::assertFalse($urlListEntry->isAlreadyInQueue());
        self::assertFalse($urlListEntry->isAlreadyInRun());
    }

    #[Test]
    public function urlAlreadyInQueueKeepsItsScheduledTime(): void
    {
        $urlListEntry = UrlListEntry::alreadyInQueue('https://example.com/', 120);

        self::assertSame(UrlListEntryStatus::AlreadyInQueue, $urlListEntry->status);
        self::assertSame(120, $urlListEntry->scheduledTime);
        self::assertTrue($urlListEntry->isAlreadyInQueue());
        self::assertFalse($urlListEntry->isAlreadyInRun());
    }

    #[Test]
    public function urlAlreadyInRunHasNoScheduledTime(): void
    {
        $urlListEntry = UrlListEntry::alreadyInRun('https://example.com/');

        self::assertSame(UrlListEntryStatus::AlreadyInRun, $urlListEntry->status);
        self::assertNull($urlListEntry->scheduledTime);
        self::assertFalse($urlListEntry->isAlreadyInQueue());
        self::assertTrue($urlListEntry->isAlreadyInRun());
    }
}
