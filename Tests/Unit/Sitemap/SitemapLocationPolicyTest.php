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

use AOE\Crawler\Sitemap\SitemapLocationPolicy;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\UriInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(SitemapLocationPolicy::class)]
final class SitemapLocationPolicyTest extends UnitTestCase
{
    #[Test]
    public function forSitemapUrlNormalizesSitemapUrl(): void
    {
        $policy = SitemapLocationPolicy::forSitemapUrl('HTTPS://Example.COM:443/sitemap.xml#top');

        self::assertInstanceOf(SitemapLocationPolicy::class, $policy);
        self::assertSame('https://example.com/sitemap.xml', (string) $policy->sitemapUrl);
        self::assertSame('https://example.com', $policy->getOrigin());
    }

    #[Test]
    public function getOriginContainsPortButNoCredentials(): void
    {
        $policy = SitemapLocationPolicy::forSitemapUrl('http://user:secret@example.com:8080/de/sitemap.xml?type=1');

        self::assertSame('http://example.com:8080', $policy?->getOrigin());
    }

    #[DataProvider('invalidSitemapUrlDataProvider')]
    #[Test]
    public function forSitemapUrlReturnsNullForInvalidUrl(string $sitemapUrl): void
    {
        self::assertNull(SitemapLocationPolicy::forSitemapUrl($sitemapUrl));
    }

    public static function invalidSitemapUrlDataProvider(): iterable
    {
        yield 'Empty' => [''];
        yield 'Without host' => ['/sitemap.xml'];
        yield 'JavaScript' => ['javascript:alert(1)'];
        yield 'File' => ['file:///etc/passwd'];
        yield 'FTP' => ['ftp://example.com/sitemap.xml'];
        yield 'Invalid port' => ['https://example.com:99999/sitemap.xml'];
        yield 'Whitespace' => ['https://example.com/site map.xml'];
    }

    #[DataProvider('allowedLocationDataProvider')]
    #[Test]
    public function resolveLocationReturnsAbsoluteUrlOfAllowedLocation(string $location, string $expected): void
    {
        self::assertSame($expected, (string) $this->resolve($location));
    }

    public static function allowedLocationDataProvider(): iterable
    {
        yield 'Absolute path' => ['/about', 'https://example.com/about'];
        yield 'Relative path is resolved against parent URL' => ['about', 'https://example.com/de/about'];
        yield 'Relative path with dots' => ['../news.xml', 'https://example.com/news.xml'];
        yield 'Absolute URL' => ['https://example.com/about', 'https://example.com/about'];
        yield 'Hostname case' => ['HTTPS://EXAMPLE.com/about', 'https://example.com/about'];
        yield 'Explicit default port' => ['https://example.com:443/about', 'https://example.com/about'];
        yield 'Protocol relative URL on same host' => ['//example.com/about', 'https://example.com/about'];
        yield 'Fragment is removed' => ['/about#team', 'https://example.com/about'];
        yield 'Query' => ['/news?tx_news[news]=1&cHash=abc', 'https://example.com/news?tx_news%5Bnews%5D=1&cHash=abc'];
    }

    #[DataProvider('rejectedLocationDataProvider')]
    #[Test]
    public function resolveLocationReturnsNullForRejectedLocation(string $location): void
    {
        self::assertNull($this->resolve($location));
    }

    public static function rejectedLocationDataProvider(): iterable
    {
        yield 'Empty' => [''];
        yield 'JavaScript' => ['javascript:alert(1)'];
        yield 'File' => ['file:///etc/passwd'];
        yield 'FTP on same host' => ['ftp://example.com/sitemap.xml'];
        yield 'Mail' => ['mailto:info@example.com'];
        yield 'Data' => ['data:text/xml,<urlset/>'];
        yield 'Other host' => ['https://other.example.org/'];
        yield 'Subdomain' => ['https://www.example.com/'];
        yield 'Protocol relative URL on other host' => ['//other.example.org/sitemap.xml'];
        yield 'Other scheme' => ['http://example.com/about'];
        yield 'Other port' => ['https://example.com:8443/about'];
        yield 'Port out of range' => ['https://example.com:99999/'];
        yield 'Port no number' => ['https://example.com:abc/'];
        yield 'Malformed protocol relative URL' => ['//'];
        yield 'Absolute URL without host' => ['https:///about'];
        yield 'Space in path' => ['/about us'];
        yield 'Space in host' => ['https://exa mple.com/'];
        yield 'Tab' => ["/about\tus"];
        yield 'Line feed' => ["/about\nus"];
        yield 'Null byte' => ["/about\0.xml"];
        yield 'Delete character' => ["/about\x7F"];
        yield 'Credentials' => ['https://user:secret@example.com/'];
    }

    #[Test]
    public function resolveLocationKeepsCredentialsOfSitemapUrlOnly(): void
    {
        $policy = SitemapLocationPolicy::forSitemapUrl('https://user:secret@example.com/sitemap.xml');
        self::assertInstanceOf(SitemapLocationPolicy::class, $policy);

        self::assertSame(
            'https://user:secret@example.com/about',
            (string) $policy->resolveLocation($policy->sitemapUrl, '/about')
        );
        self::assertSame(
            'https://example.com/about',
            (string) $policy->resolveLocation($policy->sitemapUrl, 'https://example.com/about')
        );
        self::assertNull($policy->resolveLocation($policy->sitemapUrl, 'https://other:secret@example.com/about'));
    }

    #[Test]
    public function resolveLocationAllowsOriginWithExplicitPort(): void
    {
        $policy = SitemapLocationPolicy::forSitemapUrl('https://example.com:8443/sitemap.xml');
        self::assertInstanceOf(SitemapLocationPolicy::class, $policy);

        self::assertSame(
            'https://example.com:8443/about',
            (string) $policy->resolveLocation($policy->sitemapUrl, '/about')
        );
        self::assertNull($policy->resolveLocation($policy->sitemapUrl, 'https://example.com/about'));
    }

    private function resolve(string $location): ?UriInterface
    {
        $policy = SitemapLocationPolicy::forSitemapUrl('https://example.com/sitemap.xml');
        self::assertInstanceOf(SitemapLocationPolicy::class, $policy);
        return $policy->resolveLocation(new Uri('https://example.com/de/sitemap.xml'), $location);
    }
}
