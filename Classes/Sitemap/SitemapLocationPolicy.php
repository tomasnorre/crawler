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

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Psr\Http\Message\UriInterface;

/**
 * Decides which locations of a sitemap may be requested or queued.
 *
 * The URL of the configured sitemap sets the origin: its scheme, host and port. As the sitemap protocol requires,
 * sitemaps of a sitemap index, their URLs and redirects must be on this origin. This also keeps a sitemap from
 * making the crawler request other hosts. Locations are only HTTP(S) URLs, without fragments and without user
 * credentials other than those of the configured sitemap URL.
 *
 * Guzzle's Uri lowercases scheme and host and removes default ports, so equal origins compare equal.
 *
 * @internal
 */
final readonly class SitemapLocationPolicy
{
    private const HTTP_SCHEMES = ['http', 'https'];

    /**
     * Whitespace and control characters, which are only allowed around a <loc>, not inside of it
     */
    private const INVALID_CHARACTERS = '/[\x00-\x20\x7F]/';

    private function __construct(
        public UriInterface $sitemapUrl,
    ) {
    }

    /**
     * The policy for the configured sitemap, or null if its URL is no valid HTTP(S) URL
     */
    public static function forSitemapUrl(string $sitemapUrl): ?self
    {
        $url = self::toHttpUrl($sitemapUrl);
        return $url instanceof UriInterface ? new self($url) : null;
    }

    /**
     * The origin of the sitemap, fx. "https://example.com", for messages
     */
    public function getOrigin(): string
    {
        return (string) $this->getOriginOf($this->sitemapUrl);
    }

    /**
     * The absolute URL of a location found in the parent URL, a <loc> or the target of a redirect.
     * Null if the location is not allowed.
     */
    public function resolveLocation(UriInterface $parentUrl, string $location): ?UriInterface
    {
        $url = self::toHttpUrl($location, $parentUrl);
        if (!$url instanceof UriInterface || !$this->isOnOrigin($url) || !$this->hasAllowedUserInfo($url)) {
            return null;
        }
        return $url;
    }

    private function isOnOrigin(UriInterface $url): bool
    {
        return (string) $this->getOriginOf($url) === $this->getOrigin();
    }

    /**
     * A location may keep the credentials of the configured sitemap URL, but must not bring its own
     */
    private function hasAllowedUserInfo(UriInterface $url): bool
    {
        return in_array($url->getUserInfo(), ['', $this->sitemapUrl->getUserInfo()], true);
    }

    private function getOriginOf(UriInterface $url): UriInterface
    {
        return $url->withUserInfo('')->withPath('')->withQuery('')->withFragment('');
    }

    /**
     * The absolute HTTP(S) URL of the location without fragment, or null if it is no valid HTTP(S) URL
     */
    private static function toHttpUrl(string $location, ?UriInterface $parentUrl = null): ?UriInterface
    {
        if ($location === '' || preg_match(self::INVALID_CHARACTERS, $location) === 1) {
            return null;
        }
        try {
            $url = new Uri($location);
        } catch (\InvalidArgumentException) {
            // fx. an invalid port or host
            return null;
        }
        if ($parentUrl instanceof UriInterface) {
            $url = UriResolver::resolve($parentUrl, $url);
        }
        if (!in_array($url->getScheme(), self::HTTP_SCHEMES, true) || $url->getHost() === '') {
            return null;
        }
        return $url->withFragment('');
    }
}
