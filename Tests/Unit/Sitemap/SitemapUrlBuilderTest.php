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

use AOE\Crawler\Service\PageUrlBuilder;
use AOE\Crawler\Sitemap\SitemapUrlBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(SitemapUrlBuilder::class)]
final class SitemapUrlBuilderTest extends UnitTestCase
{
    #[DataProvider('sitemapUrlDataProvider')]
    #[Test]
    public function buildUrlResolvesSitemapUrlAgainstRootPageUrl(string $sitemapUrl, string $expected): void
    {
        $pageUrlBuilder = $this->createMock(PageUrlBuilder::class);
        $pageUrlBuilder->expects(self::once())->method('buildUrl')
            ->with(1, '', 'https://base.example.com/', -1)
            ->willReturn(new Uri('http://example.com/de/'));
        $site = $this->createStub(Site::class);
        $site->method('getRootPageId')->willReturn(1);
        $siteMatcher = $this->createMock(SiteMatcher::class);
        $siteMatcher->expects(self::once())->method('matchByPageId')->with(5)->willReturn($site);

        $url = (new SitemapUrlBuilder($pageUrlBuilder, $siteMatcher))
            ->buildUrl(5, $sitemapUrl, 'https://base.example.com/', -1);

        self::assertSame($expected, (string) $url);
    }

    public static function sitemapUrlDataProvider(): iterable
    {
        yield 'Default sitemap of the root page' => ['', 'http://example.com/de/sitemap.xml'];
        yield 'Relative path' => ['news.xml?page=2', 'http://example.com/de/news.xml?page=2'];
        yield 'Absolute path' => ['/sitemap-type/news/sitemap.xml', 'http://example.com/sitemap-type/news/sitemap.xml'];
        yield 'Absolute URL' => ['https://other.example.org/map.xml', 'https://other.example.org/map.xml'];
    }

    #[Test]
    public function buildUrlUsesPageAsRootPageWithoutSite(): void
    {
        $pageUrlBuilder = $this->createMock(PageUrlBuilder::class);
        $pageUrlBuilder->expects(self::once())->method('buildUrl')
            ->with(5, '', null, 0)
            ->willReturn(new Uri('https://example.com/'));

        self::assertSame(
            'https://example.com/sitemap.xml',
            (string) $this->createSubjectWithoutSite($pageUrlBuilder)->buildUrl(5, '', null, 0)
        );
    }

    #[DataProvider('noSitemapUrlDataProvider')]
    #[Test]
    public function buildUrlReturnsNullIfSitemapUrlHasNoHost(?UriInterface $rootPageUrl): void
    {
        $pageUrlBuilder = $this->createStub(PageUrlBuilder::class);
        $pageUrlBuilder->method('buildUrl')->willReturn($rootPageUrl);

        self::assertNull($this->createSubjectWithoutSite($pageUrlBuilder)->buildUrl(5, '', null, 0));
    }

    public static function noSitemapUrlDataProvider(): iterable
    {
        yield 'No URL of the root page' => [null];
        yield 'Root page URL without host' => [new Uri('/')];
    }

    private function createSubjectWithoutSite(PageUrlBuilder $pageUrlBuilder): SitemapUrlBuilder
    {
        $siteMatcher = $this->createStub(SiteMatcher::class);
        $siteMatcher->method('matchByPageId')->willReturn(new NullSite());
        return new SitemapUrlBuilder($pageUrlBuilder, $siteMatcher);
    }
}
