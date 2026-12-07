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

use AOE\Crawler\Sitemap\Exception\SitemapFetchException;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Fetches the content of a sitemap. Redirects are followed here instead of by the HTTP client, so the
 * SitemapLocationPolicy is checked before every request.
 *
 * @internal
 */
final readonly class SitemapFetcher
{
    /**
     * The same number of redirects TYPO3 follows by default, see $GLOBALS['TYPO3_CONF_VARS']['HTTP']['allow_redirects']
     */
    public const MAX_REDIRECTS = 5;

    private const REDIRECT_STATUS_CODES = [301, 302, 303, 307, 308];

    public function __construct(
        private RequestFactory $requestFactory,
    ) {
    }

    /**
     * @throws SitemapFetchException If the sitemap can't be fetched
     */
    public function fetch(UriInterface $sitemapUrl, SitemapLocationPolicy $policy): string
    {
        $url = $sitemapUrl;
        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++) {
            $response = $this->request($url);
            if (!$this->isRedirect($response)) {
                return $this->getContent($response);
            }
            $url = $this->getRedirectTarget($url, $response, $policy);
        }
        throw new SitemapFetchException(sprintf('Not read, more than %d redirects', self::MAX_REDIRECTS), 1765065600);
    }

    private function request(UriInterface $url): ResponseInterface
    {
        try {
            return $this->requestFactory->request((string) $url, 'GET', [
                'allow_redirects' => false,
                'http_errors' => false,
                'headers' => [
                    'Accept' => 'application/xml, text/xml',
                ],
            ]);
        } catch (GuzzleException $exception) {
            throw new SitemapFetchException($exception->getMessage(), 1765065601, $exception);
        }
    }

    private function isRedirect(ResponseInterface $response): bool
    {
        return in_array($response->getStatusCode(), self::REDIRECT_STATUS_CODES, true)
            && $response->hasHeader('Location');
    }

    private function getRedirectTarget(
        UriInterface $url,
        ResponseInterface $response,
        SitemapLocationPolicy $policy
    ): UriInterface {
        $location = $response->getHeaderLine('Location');
        return $policy->resolveLocation($url, $location) ?? throw new SitemapFetchException(sprintf(
            'Redirect to "%s" not followed, only HTTP(S) URLs on %s are allowed',
            $location,
            $policy->getOrigin()
        ), 1765065602);
    }

    private function getContent(ResponseInterface $response): string
    {
        if ($response->getStatusCode() !== 200) {
            throw new SitemapFetchException(sprintf(
                'HTTP status %d %s',
                $response->getStatusCode(),
                $response->getReasonPhrase()
            ), 1765065603);
        }
        return (string) $response->getBody();
    }
}
