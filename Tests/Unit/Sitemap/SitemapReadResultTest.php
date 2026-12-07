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

use AOE\Crawler\Sitemap\SitemapEntry;
use AOE\Crawler\Sitemap\SitemapReadResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(SitemapReadResult::class)]
final class SitemapReadResultTest extends UnitTestCase
{
    #[Test]
    public function markSitemapReadReturnsWhetherSitemapIsReadTheFirstTime(): void
    {
        $subject = new SitemapReadResult();

        self::assertTrue($subject->markSitemapRead('https://example.com/sitemap.xml'));
        self::assertFalse($subject->markSitemapRead('https://example.com/sitemap.xml'));
        self::assertTrue($subject->markSitemapRead('https://example.com/news.xml'));
    }

    #[Test]
    public function addEntryKeepsFirstEntryOfUrl(): void
    {
        $subject = new SitemapReadResult();
        $subject->addEntry(new SitemapEntry('https://example.com/', 0.9));
        $subject->addEntry(new SitemapEntry('https://example.com/about'));
        $subject->addEntry(new SitemapEntry('https://example.com/', 0.1));

        self::assertEquals([
            new SitemapEntry('https://example.com/', 0.9),
            new SitemapEntry('https://example.com/about'),
        ], $subject->getEntries());
    }

    #[Test]
    public function getSkippedUrlCountReturnsNumberOfSkippedUrls(): void
    {
        $subject = new SitemapReadResult();
        self::assertSame(0, $subject->getSkippedUrlCount());

        $subject->addSkippedUrl();
        $subject->addSkippedUrl();

        self::assertSame(2, $subject->getSkippedUrlCount());
    }

    #[Test]
    public function getErrorsReturnsErrorsInOrder(): void
    {
        $subject = new SitemapReadResult();
        $subject->addError('first');
        $subject->addError('second');

        self::assertSame(['first', 'second'], $subject->getErrors());
        self::assertSame([], (new SitemapReadResult())->getErrors());
    }
}
