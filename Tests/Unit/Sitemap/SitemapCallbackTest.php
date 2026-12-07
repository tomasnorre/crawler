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

use AOE\Crawler\Configuration\ExtensionConfigurationProvider;
use AOE\Crawler\Configuration\ExtensionSettings;
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Queue\CrawlPriority;
use AOE\Crawler\Queue\CrawlUrlMessageDispatcher;
use AOE\Crawler\Queue\Message\CrawlUrlMessage;
use AOE\Crawler\Queue\QueueEntryWriter;
use AOE\Crawler\Service\PageUrlBuilder;
use AOE\Crawler\Sitemap\SitemapCallback;
use AOE\Crawler\Sitemap\SitemapFetcher;
use AOE\Crawler\Sitemap\SitemapPageResolver;
use AOE\Crawler\Sitemap\SitemapParser;
use AOE\Crawler\Sitemap\SitemapReader;
use AOE\Crawler\Sitemap\SitemapUrlBuilder;
use AOE\Crawler\Tests\Unit\FrozenClock;
use AOE\Crawler\Value\QueueEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Routing\RouteNotFoundException;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Routing\SiteRouteResult;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(SitemapCallback::class)]
final class SitemapCallbackTest extends UnitTestCase
{
    use CreatesInstanceHostChecker;

    private const SITEMAP = <<<'XML'
        <urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
            <url><loc>/</loc><priority>0.9</priority></url>
            <url><loc>/news/1</loc></url>
            <url><loc>/unknown</loc><priority>0.1</priority></url>
            <url><loc>/duplicate</loc></url>
            <url><loc>https://other.example.org/</loc></url>
            <url><loc>http://example.com/other-scheme</loc></url>
            <url><loc>javascript:alert(1)</loc></url>
        </urlset>
        XML;

    #[Test]
    public function executeAddsUrlsOfSitemapOnItsOriginToQueue(): void
    {
        $addedRows = [];
        $queueRepository = $this->createMock(QueueRepository::class);
        // "/duplicate" is queued already
        $duplicateHash = md5('{"url":"https:\/\/example.com\/duplicate","procInstructions":[""]}');
        $queueRepository->method('findPendingDuplicateQueueIds')->willReturnCallback(
            static fn (bool $timeslot, int $scheduled, int $now, int $pageId, string $parametersHash): array => $parametersHash === $duplicateHash
                ? [1]
                : []
        );
        $queueRepository->expects(self::exactly(3))->method('add')->willReturnCallback(
            static function (QueueEntry $queueEntry) use (&$addedRows): int {
                $addedRows[] = $queueEntry;
                return count($addedRows) + 100;
            }
        );
        $dispatched = [];
        $crawlUrlMessageDispatcher = $this->createMock(CrawlUrlMessageDispatcher::class);
        $crawlUrlMessageDispatcher->method('dispatch')->willReturnCallback(
            static function (CrawlUrlMessage $message, int $pageId, int $delay, ?CrawlPriority $priority) use (
                &$dispatched
            ): void {
                $dispatched[] = [$message->queueId, $pageId, $delay, $priority];
            }
        );

        $result = $this->createSubject($queueRepository, $crawlUrlMessageDispatcher)->execute([
            SitemapCallback::PARAMETER_SITEMAP_URL => 'https://example.com/sitemap.xml',
            SitemapCallback::PARAMETER_CONFIGURATION => 'sitemap',
            SitemapCallback::PARAMETER_PAGE_ID => 1,
            SitemapCallback::PARAMETER_SET_ID => 99,
        ]);

        self::assertSame([
            'sitemap' => 'https://example.com/sitemap.xml',
            'queued' => 3,
            'duplicates' => 1,
            'skipped' => 3,
            'errors' => [],
        ], $result);
        self::assertSame([
            [1, 'https://example.com/'],
            [7, 'https://example.com/news/1'],
            [1, 'https://example.com/unknown'],
        ], array_map(
            static fn (QueueEntry $queueEntry): array => [
                $queueEntry->pageId,
                json_decode($queueEntry->parameters, true)['url'],
            ],
            $addedRows
        ));
        foreach ($addedRows as $queueEntry) {
            self::assertSame(1_000_000, $queueEntry->scheduled);
            self::assertSame(99, $queueEntry->setId);
            self::assertSame('sitemap', $queueEntry->configuration);
        }
        self::assertSame([
            [101, 1, 0, CrawlPriority::High],
            [102, 7, 0, null],
            [103, 1, 0, CrawlPriority::Low],
        ], $dispatched);
    }

    #[Test]
    public function executeReturnsErrorsOfSitemap(): void
    {
        $queueRepository = $this->createMock(QueueRepository::class);
        $queueRepository->expects(self::never())->method('add');

        $result = $this->createSubject($queueRepository)->execute([
            SitemapCallback::PARAMETER_SITEMAP_URL => 'https://example.com/missing.xml',
        ]);

        self::assertSame([
            'sitemap' => 'https://example.com/missing.xml',
            'queued' => 0,
            'duplicates' => 0,
            'skipped' => 0,
            'errors' => ['https://example.com/missing.xml: HTTP status 404 Not Found'],
        ], $result);
    }

    private function createSubject(
        QueueRepository $queueRepository,
        ?CrawlUrlMessageDispatcher $crawlUrlMessageDispatcher = null
    ): SitemapCallback {
        $requestFactory = $this->createStub(RequestFactory::class);
        $requestFactory->method('request')->willReturnCallback(
            static function (string $url): ResponseInterface {
                if ($url !== 'https://example.com/sitemap.xml') {
                    return new Response('php://temp', 404);
                }
                $body = new Stream('php://temp', 'rw');
                $body->write(self::SITEMAP);
                return new Response($body);
            }
        );

        $extensionConfigurationProvider = $this->createStub(ExtensionConfigurationProvider::class);
        $extensionConfigurationProvider->method('getExtensionSettings')->willReturn(new ExtensionSettings());
        $clock = new FrozenClock(1_000_000);
        $queueEntryWriter = new QueueEntryWriter(
            $queueRepository,
            $this->createStub(EventDispatcherInterface::class),
            $this->createStub(PageUrlBuilder::class),
            $crawlUrlMessageDispatcher ?? $this->createStub(CrawlUrlMessageDispatcher::class),
            $extensionConfigurationProvider,
            $clock,
            new SitemapUrlBuilder($this->createStub(PageUrlBuilder::class), $this->createStub(SiteMatcher::class)),
        );

        return new SitemapCallback(
            new SitemapReader(
                new SitemapFetcher($requestFactory),
                new SitemapParser(),
                $this->createInstanceHostChecker()
            ),
            new SitemapPageResolver($this->createSiteMatcher()),
            $queueEntryWriter,
            $clock,
        );
    }

    /**
     * A site matcher that knows the root page (1) and the news page (7) of example.com
     */
    private function createSiteMatcher(): SiteMatcher
    {
        $router = $this->createStub(RouterInterface::class);
        $router->method('matchRequest')->willReturnCallback(
            static fn (ServerRequestInterface $request): PageArguments => match ($request->getUri()->getPath()) {
                '/' => new PageArguments(1, '0', []),
                '/news/1' => new PageArguments(7, '0', []),
                default => throw new RouteNotFoundException('Not found', 1),
            }
        );
        $site = $this->createStub(Site::class);
        $site->method('getRouter')->willReturn($router);
        $siteMatcher = $this->createStub(SiteMatcher::class);
        $siteMatcher->method('matchRequest')->willReturnCallback(
            static fn (ServerRequestInterface $request): SiteRouteResult => new SiteRouteResult(
                $request->getUri(),
                $site
            )
        );
        return $siteMatcher;
    }
}
