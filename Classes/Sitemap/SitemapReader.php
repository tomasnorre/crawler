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
use Psr\Http\Message\UriInterface;

/**
 * Reads the URLs of an XML sitemap. The sitemaps of a sitemap index, like the one of EXT:seo, are read as well.
 *
 * The sitemap must be on a host of this TYPO3 instance, see InstanceHostChecker.
 * Every location is resolved against the sitemap it is found in and checked with the SitemapLocationPolicy:
 * sitemaps that are not allowed are not requested and reported as error, URLs that are not allowed are skipped.
 *
 * @internal
 */
final readonly class SitemapReader
{
    /**
     * The number of sitemap index levels followed below the sitemap
     */
    public const MAX_DEPTH = 3;

    public function __construct(
        private SitemapFetcher $sitemapFetcher,
        private SitemapParser $sitemapParser,
        private InstanceHostChecker $instanceHostChecker,
    ) {
    }

    public function read(string $sitemapUrl): SitemapReadResult
    {
        $result = new SitemapReadResult();
        $policy = SitemapLocationPolicy::forSitemapUrl($sitemapUrl);
        if (!$policy instanceof SitemapLocationPolicy) {
            $result->addError(sprintf('%s: Not read, it is no valid HTTP(S) URL', $this->escape($sitemapUrl)));
            return $result;
        }
        if (!$this->instanceHostChecker->isInstanceHost($policy->sitemapUrl->getHost())) {
            $result->addError(sprintf(
                '%s: Not read, only hosts of the sites of this TYPO3 instance are allowed, no IP addresses or localhost',
                $policy->sitemapUrl
            ));
            return $result;
        }
        $this->readSitemap($policy->sitemapUrl, 0, $result, $policy);
        return $result;
    }

    private function readSitemap(
        UriInterface $sitemapUrl,
        int $depth,
        SitemapReadResult $result,
        SitemapLocationPolicy $policy
    ): void {
        if (!$result->markSitemapRead((string) $sitemapUrl)) {
            return;
        }
        if ($depth > self::MAX_DEPTH) {
            $result->addError(sprintf(
                '%s: Not read, sitemap indexes are nested more than %d levels',
                $sitemapUrl,
                self::MAX_DEPTH
            ));
            return;
        }

        try {
            $xml = $this->sitemapFetcher->fetch($sitemapUrl, $policy);
            $document = $this->sitemapParser->parse($xml, (string) $sitemapUrl);
        } catch (SitemapFetchException|\UnexpectedValueException $exception) {
            $result->addError($sitemapUrl . ': ' . $exception->getMessage());
            return;
        }

        $this->addEntries($document, $sitemapUrl, $result, $policy);
        foreach ($document->sitemapLocations as $location) {
            $subSitemapUrl = $policy->resolveLocation($sitemapUrl, $location);
            if (!$subSitemapUrl instanceof UriInterface) {
                $result->addError(sprintf(
                    '%s: Sitemap "%s" not read, only HTTP(S) URLs on %s are allowed',
                    $sitemapUrl,
                    $this->escape($location),
                    $policy->getOrigin()
                ));
                continue;
            }
            $this->readSitemap($subSitemapUrl, $depth + 1, $result, $policy);
        }
    }

    private function addEntries(
        SitemapDocument $document,
        UriInterface $sitemapUrl,
        SitemapReadResult $result,
        SitemapLocationPolicy $policy
    ): void {
        foreach ($document->entries as $entry) {
            $url = $policy->resolveLocation($sitemapUrl, $entry->url);
            if (!$url instanceof UriInterface) {
                $result->addSkippedUrl();
                continue;
            }
            $result->addEntry(new SitemapEntry((string) $url, $entry->priority));
        }
    }

    /**
     * Control characters of a location are shown escaped in the crawler log
     */
    private function escape(string $location): string
    {
        return addcslashes($location, "\0..\37\177");
    }
}
