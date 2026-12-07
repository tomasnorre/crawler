<?php

declare(strict_types=1);

namespace AOE\Crawler\Service;

/*
 * (c) 2021 Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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
use Doctrine\DBAL\Driver\Exception;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Builds the frontend URL of a page, which the crawler requests.
 *
 * Not final, so tests of its users can replace it, as it reads the pages from the database.
 *
 * @internal since v9.2.5
 */
class PageUrlBuilder
{
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly SiteMatcher $siteMatcher
    ) {
    }

    /**
     * Builds the URL of the page with the query string, by the router of the site if the page has one. Returns null
     * if the query string asks for a language the page doesn't exist in.
     *
     * @param int $httpsOrHttp see tx_crawler_configuration.force_ssl
     * @throws SiteNotFoundException
     * @throws InvalidRouteArgumentsException
     * @throws Exception
     */
    public function buildUrl(
        int $pageUid,
        string $queryString,
        ?string $alternativeBaseUrl,
        int $httpsOrHttp
    ): ?UriInterface {
        $url = new Uri();
        $site = $this->siteMatcher->matchByPageId($pageUid);
        if ($site instanceof Site) {
            $url = $this->getUrlFromSite($site, $pageUid, $queryString, $alternativeBaseUrl);
            if (!$url instanceof UriInterface) {
                return null;
            }
        }

        return $this->applyScheme($url, $httpsOrHttp);
    }

    /**
     * @throws InvalidRouteArgumentsException
     * @throws Exception
     */
    private function getUrlFromSite(
        Site $site,
        int $pageUid,
        string $queryString,
        ?string $alternativeBaseUrl
    ): ?UriInterface {
        $queryString = ltrim($queryString, '?&');
        $queryParts = [];
        parse_str($queryString, $queryParts);
        unset($queryParts['id']);

        if (!empty($queryParts['L']) && !$this->pageExistsInLanguage($site, $pageUid, (int) $queryParts['L'])) {
            return null;
        }

        // workaround as long as we don't have native language support in crawler configurations
        if (isset($queryParts['L'])) {
            $queryParts['_language'] = $queryParts['L'];
            unset($queryParts['L']);
            // Throws an exception if the site has no such language
            $site->getLanguageById((int) $queryParts['_language']);
        }
        $url = $site->getRouter()->generateUri($pageUid, $queryParts);
        if (!empty($alternativeBaseUrl)) {
            $url = $this->applyAlternativeBaseUrl($url, new Uri($alternativeBaseUrl));
        }
        return $url;
    }

    /**
     * Checks whether the page, or one of its translations into the language or its fallback languages, exists
     *
     * @throws Exception
     */
    private function pageExistsInLanguage(Site $site, int $pageUid, int $languageId): bool
    {
        $requestedLanguage = $site->getLanguageById($languageId);
        $languages = array_merge([$languageId], $requestedLanguage->getFallbackLanguageIds());

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $query = $queryBuilder->select('*')
            ->from('pages')
            ->orWhere(
                $queryBuilder->expr()->eq('uid', $pageUid),
                $queryBuilder->expr()->eq('l10n_parent', $pageUid)
            )->andWhere($queryBuilder->expr()->in('sys_language_uid', $languages))->executeQuery();
        $rows = $query->fetchAssociative();

        return !empty($rows);
    }

    private function applyAlternativeBaseUrl(UriInterface $url, UriInterface $alternativeBaseUrl): UriInterface
    {
        $url = $url->withHost($alternativeBaseUrl->getHost());
        $url = $url->withScheme($alternativeBaseUrl->getScheme());
        $url = $url->withPort($alternativeBaseUrl->getPort());
        if ($userInfo = $alternativeBaseUrl->getUserInfo()) {
            $url = $url->withUserInfo($userInfo);
        }
        return $url;
    }

    /**
     * @param int $httpsOrHttp see tx_crawler_configuration.force_ssl
     */
    private function applyScheme(UriInterface $url, int $httpsOrHttp): UriInterface
    {
        if ($httpsOrHttp === -1) {
            return $url->withScheme('http');
        }
        if ($httpsOrHttp === 1) {
            return $url->withScheme('https');
        }
        return $url;
    }
}
