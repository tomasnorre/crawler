<?php

declare(strict_types=1);

namespace AOE\Crawler\Sitemap;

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
use GuzzleHttp\Psr7\UriResolver;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Builds the URL of the XML sitemap of a sitemap configuration
 *
 * @internal
 */
final readonly class SitemapUrlBuilder
{
    /**
     * The sitemap of a sitemap configuration without sitemap URL, relative to the root page of the site
     */
    public const DEFAULT_SITEMAP = 'sitemap.xml';

    public function __construct(
        private PageUrlBuilder $pageUrlBuilder,
        private SiteMatcher $siteMatcher,
    ) {
    }

    /**
     * An absolute sitemap URL is used as it is. A path is resolved against the URL of the root page of the site,
     * which also is the base of the default "sitemap.xml". Returns null if the URL has no host, as the sitemap
     * is fetched by HTTP: a site with a base without host, like "/", needs a base URL.
     *
     * @param string $sitemapUrl The sitemap URL of the configuration, empty for the default
     * @param int $httpsOrHttp see tx_crawler_configuration.force_ssl
     */
    public function buildUrl(
        int $pageUid,
        string $sitemapUrl,
        ?string $alternativeBaseUrl,
        int $httpsOrHttp
    ): ?UriInterface {
        $site = $this->siteMatcher->matchByPageId($pageUid);
        $rootPageUid = $site instanceof Site ? $site->getRootPageId() : $pageUid;
        $rootPageUrl = $this->pageUrlBuilder->buildUrl($rootPageUid, '', $alternativeBaseUrl, $httpsOrHttp);
        if (!$rootPageUrl instanceof UriInterface) {
            return null;
        }

        $url = UriResolver::resolve($rootPageUrl, new Uri($sitemapUrl === '' ? self::DEFAULT_SITEMAP : $sitemapUrl));
        return $url->getHost() === '' ? null : $url;
    }
}
