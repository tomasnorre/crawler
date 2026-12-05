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

use AOE\Crawler\Sitemap\SitemapDocument;
use AOE\Crawler\Sitemap\SitemapEntry;
use AOE\Crawler\Sitemap\SitemapParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(SitemapParser::class)]
#[CoversClass(SitemapDocument::class)]
final class SitemapParserTest extends UnitTestCase
{
    #[Test]
    public function parseReturnsUrlsWithPrioritiesOfUrlset(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
                <url>
                    <loc> https://example.com/ </loc>
                    <lastmod>2026-12-01</lastmod>
                    <priority>0.8</priority>
                </url>
                <url>
                    <loc>https://example.com/news?tx_news[news]=1&amp;cHash=abc</loc>
                </url>
                <url>
                    <loc>https://example.com/invalid-priority</loc>
                    <priority>high</priority>
                </url>
            </urlset>
            XML;

        self::assertEquals(new SitemapDocument([
            new SitemapEntry('https://example.com/', 0.8),
            new SitemapEntry('https://example.com/news?tx_news%5Bnews%5D=1&cHash=abc'),
            new SitemapEntry('https://example.com/invalid-priority'),
        ]), (new SitemapParser())->parse($xml, 'https://example.com/sitemap.xml'));
    }

    #[Test]
    public function parseReturnsSitemapsOfSitemapIndex(): void
    {
        $xml = <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
                <sitemap>
                    <loc>https://example.com/sitemap-type/pages/sitemap.xml</loc>
                    <lastmod>2026-12-01T10:00:00+00:00</lastmod>
                </sitemap>
                <sitemap>
                    <loc>/sitemap-type/news/sitemap.xml</loc>
                </sitemap>
            </sitemapindex>
            XML;

        self::assertEquals(new SitemapDocument([], [
            'https://example.com/sitemap-type/pages/sitemap.xml',
            'https://example.com/sitemap-type/news/sitemap.xml',
        ]), (new SitemapParser())->parse($xml, 'https://example.com/sitemap.xml'));
    }

    #[DataProvider('relativeUrlDataProvider')]
    #[Test]
    public function parseResolvesRelativeUrlsAgainstSitemapUrl(string $location, string $expected): void
    {
        $xml = '<urlset><url><loc>' . $location . '</loc></url></urlset>';

        self::assertSame(
            $expected,
            (new SitemapParser())->parse($xml, 'https://example.com/de/sitemap.xml')->entries[0]->url
        );
    }

    public static function relativeUrlDataProvider(): iterable
    {
        yield 'Absolute path' => ['/about-us', 'https://example.com/about-us'];
        yield 'Relative path' => ['about-us', 'https://example.com/de/about-us'];
        yield 'Absolute URL on other host' => ['http://other.example.org/', 'http://other.example.org/'];
        yield 'Protocol relative URL' => ['//cdn.example.com/page', 'https://cdn.example.com/page'];
    }

    #[Test]
    public function parseSkipsEntriesWithoutValidLocation(): void
    {
        $xml = <<<'XML'
            <urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
                <url><priority>0.5</priority></url>
                <url><loc>   </loc></url>
                <url><loc>https://example.com:99999/</loc></url>
                <url><loc>https://example.com/valid</loc></url>
            </urlset>
            XML;

        self::assertEquals(
            [new SitemapEntry('https://example.com/valid')],
            (new SitemapParser())->parse($xml, 'https://example.com/sitemap.xml')->entries
        );
    }

    #[Test]
    public function parseIgnoresElementsOutsideOfUrlsetAndSitemapIndex(): void
    {
        $xml = '<html><url><loc>https://example.com/</loc></url><sitemap><loc>https://example.com/x.xml</loc></sitemap></html>';

        self::assertEquals(
            new SitemapDocument(),
            (new SitemapParser())->parse($xml, 'https://example.com/sitemap.xml')
        );
    }

    #[DataProvider('invalidXmlDataProvider')]
    #[Test]
    public function parseThrowsExceptionForInvalidXml(string $xml): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionCode(1764633600);
        $this->expectExceptionMessage('"https://example.com/sitemap.xml" is no valid XML sitemap');

        (new SitemapParser())->parse($xml, 'https://example.com/sitemap.xml');
    }

    public static function invalidXmlDataProvider(): iterable
    {
        yield 'Empty' => [''];
        yield 'Whitespace' => [" \n"];
        yield 'HTML' => ['<html><body><p>Not found</body></html>'];
    }

    #[Test]
    public function parseClearsItsXmlErrors(): void
    {
        $useInternalErrors = libxml_use_internal_errors(true);
        try {
            $this->parseBrokenXml();
            self::assertSame([], libxml_get_errors());
            self::assertTrue(libxml_use_internal_errors());
        } finally {
            libxml_use_internal_errors($useInternalErrors);
        }
    }

    #[Test]
    public function parseRestoresXmlErrorHandling(): void
    {
        $useInternalErrors = libxml_use_internal_errors(false);
        try {
            $this->parseBrokenXml();
            self::assertFalse(libxml_use_internal_errors());
        } finally {
            libxml_use_internal_errors($useInternalErrors);
        }
    }

    private function parseBrokenXml(): void
    {
        try {
            (new SitemapParser())->parse('<broken', 'https://example.com/sitemap.xml');
            self::fail('Broken XML must not be parsed');
        } catch (\UnexpectedValueException) {
        }
    }
}
