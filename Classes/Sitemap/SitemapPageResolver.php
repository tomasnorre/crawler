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

use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Routing\RouteNotFoundException;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Routing\SiteRouteResult;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Finds the page a URL of a sitemap belongs to, fx. the detail page of a news record
 *
 * @internal
 */
final readonly class SitemapPageResolver
{
    public function __construct(
        private SiteMatcher $siteMatcher,
    ) {
    }

    /**
     * @return int|null The page id, or null if the URL belongs to no page of a site
     */
    public function resolvePageId(string $url): ?int
    {
        try {
            $request = new ServerRequest($url, 'GET');
            $siteRouteResult = $this->siteMatcher->matchRequest($request);
            if (!$siteRouteResult instanceof SiteRouteResult) {
                return null;
            }
            $site = $siteRouteResult->getSite();
            if (!$site instanceof Site) {
                return null;
            }
            $pageArguments = $site->getRouter()->matchRequest(
                $request->withAttribute('site', $site)->withAttribute('language', $siteRouteResult->getLanguage()),
                $siteRouteResult
            );
        } catch (RouteNotFoundException|\InvalidArgumentException) {
            return null;
        }

        return $pageArguments instanceof PageArguments ? $pageArguments->getPageId() : null;
    }
}
