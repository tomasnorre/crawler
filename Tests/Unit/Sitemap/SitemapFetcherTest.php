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

use AOE\Crawler\Sitemap\Exception\SitemapFetchException;
use AOE\Crawler\Sitemap\SitemapFetcher;
use AOE\Crawler\Sitemap\SitemapLocationPolicy;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(SitemapFetcher::class)]
#[CoversClass(SitemapFetchException::class)]
final class SitemapFetcherTest extends UnitTestCase
{
    private const SITEMAP_URL = 'https://example.com/sitemap.xml';

    /**
     * @var list<string>
     */
    private array $requestedUrls = [];

    #[Test]
    public function fetchReturnsContentWithoutLettingHttpClientFollowRedirects(): void
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects(self::once())->method('request')
            ->with(self::SITEMAP_URL, 'GET', [
                'allow_redirects' => false,
                'http_errors' => false,
                'headers' => [
                    'Accept' => 'application/xml, text/xml',
                ],
            ])
            ->willReturn($this->contentResponse('<urlset/>'));

        self::assertSame('<urlset/>', $this->fetch(new SitemapFetcher($requestFactory)));
    }

    #[Test]
    public function fetchFollowsRedirectsOnOriginOfSitemap(): void
    {
        $content = $this->fetch($this->createFetcher([
            self::SITEMAP_URL => $this->redirectResponse(301, '/de/sitemap.xml'),
            'https://example.com/de/sitemap.xml' => $this->redirectResponse(302, 'index.xml'),
            'https://example.com/de/index.xml' => $this->redirectResponse(303, 'HTTPS://EXAMPLE.COM:443/a.xml#top'),
            'https://example.com/a.xml' => $this->redirectResponse(307, '/b.xml'),
            'https://example.com/b.xml' => $this->redirectResponse(308, '/c.xml'),
            'https://example.com/c.xml' => $this->contentResponse('<urlset/>'),
        ]));

        self::assertSame('<urlset/>', $content);
        self::assertCount(6, $this->requestedUrls);
    }

    #[DataProvider('rejectedRedirectDataProvider')]
    #[Test]
    public function fetchNeverRequestsRejectedRedirectTarget(string $location): void
    {
        $fetcher = $this->createFetcher([
            self::SITEMAP_URL => $this->redirectResponse(302, $location),
        ]);

        try {
            $this->fetch($fetcher);
            self::fail('A rejected redirect must not be followed');
        } catch (SitemapFetchException $exception) {
            self::assertSame(1765065602, $exception->getCode());
            self::assertSame(
                sprintf(
                    'Redirect to "%s" not followed, only HTTP(S) URLs on https://example.com are allowed',
                    $location
                ),
                $exception->getMessage()
            );
        }
        self::assertSame([self::SITEMAP_URL], $this->requestedUrls);
    }

    public static function rejectedRedirectDataProvider(): iterable
    {
        yield 'Other host' => ['https://other.example.org/sitemap.xml'];
        yield 'Protocol relative URL on other host' => ['//127.0.0.1/sitemap.xml'];
        yield 'Other scheme' => ['http://example.com/sitemap.xml'];
        yield 'Other port' => ['https://example.com:8443/sitemap.xml'];
        yield 'File' => ['file:///etc/passwd'];
        yield 'Credentials' => ['https://user:secret@example.com/sitemap.xml'];
    }

    #[Test]
    public function fetchFollowsAtMostMaximumNumberOfRedirects(): void
    {
        $responses = [];
        for ($redirect = 0; $redirect <= SitemapFetcher::MAX_REDIRECTS; $redirect++) {
            $responses['https://example.com/' . $redirect . '.xml'] = $this->redirectResponse(
                302,
                '/' . ($redirect + 1) . '.xml'
            );
        }

        $this->expectException(SitemapFetchException::class);
        $this->expectExceptionCode(1765065600);
        $this->expectExceptionMessage('Not read, more than 5 redirects');

        try {
            $this->createFetcher($responses)->fetch(new Uri('https://example.com/0.xml'), $this->createPolicy());
        } finally {
            self::assertSame(5, SitemapFetcher::MAX_REDIRECTS);
            self::assertCount(6, $this->requestedUrls);
        }
    }

    #[DataProvider('errorResponseDataProvider')]
    #[Test]
    public function fetchThrowsExceptionForResponseWithoutSitemap(ResponseInterface $response, string $message): void
    {
        $this->expectException(SitemapFetchException::class);
        $this->expectExceptionCode(1765065603);
        $this->expectExceptionMessage($message);

        $this->fetch($this->createFetcher([
            self::SITEMAP_URL => $response,
        ]));
    }

    public static function errorResponseDataProvider(): iterable
    {
        yield 'Not found' => [new Response('php://temp', 404), 'HTTP status 404 Not Found'];
        yield 'Redirect without location' => [new Response('php://temp', 302), 'HTTP status 302 Found'];
        yield 'Not modified is no redirect' => [
            new Response('php://temp', 304, [
                'Location' => '/other.xml',
            ]),
            'HTTP status 304 Not Modified',
        ];
        yield 'No content' => [new Response('php://temp', 204), 'HTTP status 204 No Content'];
    }

    #[Test]
    public function fetchThrowsExceptionForFailedRequest(): void
    {
        $transferException = new TransferException('Connection refused');
        $requestFactory = $this->createStub(RequestFactory::class);
        $requestFactory->method('request')->willThrowException($transferException);

        try {
            $this->fetch(new SitemapFetcher($requestFactory));
            self::fail('A failed request must throw an exception');
        } catch (SitemapFetchException $exception) {
            self::assertSame('Connection refused', $exception->getMessage());
            self::assertSame(1765065601, $exception->getCode());
            self::assertSame($transferException, $exception->getPrevious());
        }
    }

    private function fetch(SitemapFetcher $fetcher): string
    {
        $policy = $this->createPolicy();
        return $fetcher->fetch($policy->sitemapUrl, $policy);
    }

    private function createPolicy(): SitemapLocationPolicy
    {
        $policy = SitemapLocationPolicy::forSitemapUrl(self::SITEMAP_URL);
        self::assertInstanceOf(SitemapLocationPolicy::class, $policy);
        return $policy;
    }

    /**
     * @param array<string, ResponseInterface> $responses By URL, other URLs must not be requested
     */
    private function createFetcher(array $responses): SitemapFetcher
    {
        $requestFactory = $this->createStub(RequestFactory::class);
        $requestFactory->method('request')->willReturnCallback(
            function (string $url) use ($responses): ResponseInterface {
                $this->requestedUrls[] = $url;
                return $responses[$url] ?? throw new \LogicException('Unexpected request of ' . $url);
            }
        );
        return new SitemapFetcher($requestFactory);
    }

    private function redirectResponse(int $statusCode, string $location): ResponseInterface
    {
        return new Response('php://temp', $statusCode, [
            'Location' => $location,
        ]);
    }

    private function contentResponse(string $content): ResponseInterface
    {
        $body = new Stream('php://temp', 'rw');
        $body->write($content);
        return new Response($body);
    }
}
