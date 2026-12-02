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

use AOE\Crawler\Sitemap\SitemapPageResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Routing\RouteNotFoundException;
use TYPO3\CMS\Core\Routing\RouteResultInterface;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Routing\SiteRouteResult;
use TYPO3\CMS\Core\Site\Entity\NullSite;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(SitemapPageResolver::class)]
final class SitemapPageResolverTest extends UnitTestCase
{
    #[Test]
    public function resolvePageIdReturnsPageIdOfMatchedRoute(): void
    {
        $language = $this->createStub(SiteLanguage::class);
        $router = $this->createMock(RouterInterface::class);
        $site = $this->createStub(Site::class);
        $site->method('getRouter')->willReturn($router);
        $siteRouteResult = new SiteRouteResult(new Uri('https://example.com/news/1'), $site, $language, 'news/1');
        $siteMatcher = $this->createMock(SiteMatcher::class);
        $siteMatcher->expects(self::once())->method('matchRequest')->with(self::callback(
            static fn (ServerRequestInterface $request): bool => (string) $request->getUri() === 'https://example.com/news/1'
                && $request->getMethod() === 'GET'
        ))->willReturn($siteRouteResult);
        $router->expects(self::once())->method('matchRequest')->with(
            self::callback(
                static fn (ServerRequestInterface $request): bool => $request->getAttribute('site') === $site
                    && $request->getAttribute('language') === $language
            ),
            $siteRouteResult
        )->willReturn(new PageArguments(42, '0', []));

        self::assertSame(42, (new SitemapPageResolver($siteMatcher))->resolvePageId('https://example.com/news/1'));
    }

    #[Test]
    public function resolvePageIdReturnsNullIfNoSiteMatches(): void
    {
        $siteMatcher = $this->createStub(SiteMatcher::class);
        $siteMatcher->method('matchRequest')->willReturn(
            new SiteRouteResult(new Uri('https://example.com/'), new NullSite())
        );

        self::assertNull((new SitemapPageResolver($siteMatcher))->resolvePageId('https://example.com/'));
    }

    #[Test]
    public function resolvePageIdReturnsNullIfSiteMatcherReturnsOtherResult(): void
    {
        $siteMatcher = $this->createStub(SiteMatcher::class);
        $siteMatcher->method('matchRequest')->willReturn($this->createStub(RouteResultInterface::class));

        self::assertNull((new SitemapPageResolver($siteMatcher))->resolvePageId('https://example.com/'));
    }

    #[Test]
    public function resolvePageIdReturnsNullIfRouterReturnsNoPageArguments(): void
    {
        self::assertNull($this->createResolverWithRouterResult($this->createStub(RouteResultInterface::class))
            ->resolvePageId('https://example.com/'));
    }

    #[Test]
    public function resolvePageIdReturnsNullIfNoPageMatches(): void
    {
        self::assertNull($this->createResolverWithRouterResult(new RouteNotFoundException('Not found', 1))
            ->resolvePageId('https://example.com/unknown'));
    }

    #[Test]
    public function resolvePageIdReturnsNullForInvalidUrl(): void
    {
        $siteMatcher = $this->createMock(SiteMatcher::class);
        $siteMatcher->expects(self::never())->method('matchRequest');

        self::assertNull((new SitemapPageResolver($siteMatcher))->resolvePageId('https://example.com:99999/'));
    }

    private function createResolverWithRouterResult(RouteResultInterface|\Throwable $result): SitemapPageResolver
    {
        $router = $this->createStub(RouterInterface::class);
        if ($result instanceof \Throwable) {
            $router->method('matchRequest')->willThrowException($result);
        } else {
            $router->method('matchRequest')->willReturn($result);
        }
        $site = $this->createStub(Site::class);
        $site->method('getRouter')->willReturn($router);
        $siteMatcher = $this->createStub(SiteMatcher::class);
        $siteMatcher->method('matchRequest')->willReturn(new SiteRouteResult(new Uri('https://example.com/'), $site));
        return new SitemapPageResolver($siteMatcher);
    }
}
