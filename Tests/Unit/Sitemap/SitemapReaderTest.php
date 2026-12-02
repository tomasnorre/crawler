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
use AOE\Crawler\Sitemap\SitemapParser;
use AOE\Crawler\Sitemap\SitemapReader;
use AOE\Crawler\Sitemap\SitemapReadResult;
use GuzzleHttp\Exception\TransferException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(SitemapReader::class)]
#[CoversClass(SitemapReadResult::class)]
final class SitemapReaderTest extends UnitTestCase
{
    #[Test]
    public function readReturnsUrlsOfSitemap(): void
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects(self::once())->method('request')
            ->with('https://example.com/sitemap.xml', 'GET', [
                'http_errors' => false,
                'headers' => [
                    'Accept' => 'application/xml, text/xml',
                ],
            ])
            ->willReturn(self::xmlResponse($this->urlset(['/', '/about'], '0.7')));

        $result = (new SitemapReader($requestFactory, new SitemapParser()))->read('https://example.com/sitemap.xml');

        self::assertEquals([
            new SitemapEntry('https://example.com/', 0.7),
            new SitemapEntry('https://example.com/about', 0.7),
        ], $result->getEntries());
        self::assertSame([], $result->getErrors());
    }

    #[Test]
    public function readFollowsSitemapIndexAndRemovesDuplicates(): void
    {
        $result = $this->createReader([
            'https://example.com/sitemap.xml' => $this->sitemapIndex(['/pages.xml', '/news.xml', '/pages.xml']),
            'https://example.com/pages.xml' => $this->urlset(['/', '/about']),
            'https://example.com/news.xml' => $this->urlset(['/news/1', '/about']),
        ])->read('https://example.com/sitemap.xml');

        self::assertSame(
            ['https://example.com/', 'https://example.com/about', 'https://example.com/news/1'],
            array_map(static fn (SitemapEntry $entry): string => $entry->url, $result->getEntries())
        );
        self::assertSame([], $result->getErrors());
    }

    #[Test]
    public function readReportsErrorsAndContinuesWithOtherSitemaps(): void
    {
        $result = $this->createReader([
            'https://example.com/sitemap.xml' => $this->sitemapIndex(
                ['/missing.xml', '/broken.xml', '/offline.xml', '/pages.xml']
            ),
            'https://example.com/missing.xml' => new Response('php://temp', 404),
            'https://example.com/broken.xml' => 'no xml',
            'https://example.com/offline.xml' => new TransferException('Connection refused'),
            'https://example.com/pages.xml' => $this->urlset(['/']),
        ])->read('https://example.com/sitemap.xml');

        self::assertEquals([new SitemapEntry('https://example.com/')], $result->getEntries());
        self::assertSame([
            'https://example.com/missing.xml: HTTP status 404 Not Found',
            'https://example.com/broken.xml: "https://example.com/broken.xml" is no valid XML sitemap',
            'https://example.com/offline.xml: Connection refused',
        ], $result->getErrors());
    }

    #[Test]
    public function readStopsAtMaximumDepthOfSitemapIndexes(): void
    {
        $result = $this->createReader([
            'https://example.com/0.xml' => $this->sitemapIndex(['/1.xml']),
            'https://example.com/1.xml' => $this->sitemapIndex(['/2.xml']),
            'https://example.com/2.xml' => $this->sitemapIndex(['/3.xml']),
            // 4.xml is not requested at all, 0.xml was read before
            'https://example.com/3.xml' => $this->sitemapIndex(['/4.xml', '/0.xml']),
        ])->read('https://example.com/0.xml');

        self::assertSame(3, SitemapReader::MAX_DEPTH);
        self::assertSame([], $result->getEntries());
        self::assertSame(
            ['https://example.com/4.xml: Not read, sitemap indexes are nested more than 3 levels'],
            $result->getErrors()
        );
    }

    #[Test]
    public function readReadsUrlsOfLastAllowedSitemapIndexLevel(): void
    {
        $result = $this->createReader([
            'https://example.com/0.xml' => $this->sitemapIndex(['/1.xml']),
            'https://example.com/1.xml' => $this->sitemapIndex(['/2.xml']),
            'https://example.com/2.xml' => $this->sitemapIndex(['/3.xml']),
            'https://example.com/3.xml' => $this->urlset(['/deep']),
        ])->read('https://example.com/0.xml');

        self::assertEquals([new SitemapEntry('https://example.com/deep')], $result->getEntries());
        self::assertSame([], $result->getErrors());
    }

    /**
     * @param array<string, string|ResponseInterface|\Throwable> $responses By URL, a string is an XML response
     */
    private function createReader(array $responses): SitemapReader
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects(self::exactly(count($responses)))->method('request')->willReturnCallback(
            static function (string $url) use ($responses): ResponseInterface {
                $response = $responses[$url] ?? throw new \LogicException('Unexpected request of ' . $url);
                if ($response instanceof \Throwable) {
                    throw $response;
                }
                return is_string($response) ? self::xmlResponse($response) : $response;
            }
        );
        return new SitemapReader($requestFactory, new SitemapParser());
    }

    private static function xmlResponse(string $xml): ResponseInterface
    {
        $body = new Stream('php://temp', 'rw');
        $body->write($xml);
        return new Response($body, 200, [
            'Content-Type' => 'application/xml',
        ]);
    }

    /**
     * @param list<string> $paths
     */
    private function urlset(array $paths, ?string $priority = null): string
    {
        $urls = '';
        foreach ($paths as $path) {
            $urls .= '<url><loc>' . $path . '</loc>'
                . ($priority !== null ? '<priority>' . $priority . '</priority>' : '') . '</url>';
        }
        return '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $urls . '</urlset>';
    }

    /**
     * @param list<string> $paths
     */
    private function sitemapIndex(array $paths): string
    {
        $sitemaps = '';
        foreach ($paths as $path) {
            $sitemaps .= '<sitemap><loc>' . $path . '</loc></sitemap>';
        }
        return '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . $sitemaps . '</sitemapindex>';
    }
}
