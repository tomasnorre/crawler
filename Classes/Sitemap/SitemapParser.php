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

/**
 * Parses an XML sitemap, see https://www.sitemaps.org/protocol.html
 *
 * Relative URLs, like the ones TYPO3 renders for a site without host in its base, are resolved
 * against the URL of the sitemap.
 *
 * @internal
 */
final class SitemapParser
{
    private const URL_QUERY = '/*[local-name()="urlset"]/*[local-name()="url"]';
    private const SITEMAP_QUERY = '/*[local-name()="sitemapindex"]/*[local-name()="sitemap"]';

    /**
     * @throws \UnexpectedValueException If the content is no XML
     */
    public function parse(string $xml, string $sitemapUrl): SitemapDocument
    {
        $xpath = new \DOMXPath($this->loadDocument($xml, $sitemapUrl));
        $baseUri = new Uri($sitemapUrl);

        $entries = [];
        foreach ($this->getLocations($xpath, self::URL_QUERY, $baseUri) as [$url, $element]) {
            $entries[] = new SitemapEntry($url, $this->getPriority($xpath, $element));
        }

        $sitemapUrls = [];
        foreach ($this->getLocations($xpath, self::SITEMAP_QUERY, $baseUri) as [$url]) {
            $sitemapUrls[] = $url;
        }

        return new SitemapDocument($entries, $sitemapUrls);
    }

    private function loadDocument(string $xml, string $sitemapUrl): \DOMDocument
    {
        $document = new \DOMDocument();
        $useInternalErrors = libxml_use_internal_errors(true);
        // LIBXML_NONET: never load external resources. An empty string is no XML, but a ValueError.
        $loaded = $xml !== '' && $document->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($useInternalErrors);

        if (!$loaded) {
            throw new \UnexpectedValueException(sprintf('"%s" is no valid XML sitemap', $sitemapUrl), 1764633600);
        }
        return $document;
    }

    /**
     * The absolute URLs of the <loc> elements of the elements matching the query, with their element
     *
     * @return \Generator<int, array{string, \DOMElement}>
     */
    private function getLocations(\DOMXPath $xpath, string $query, Uri $baseUri): \Generator
    {
        $elements = $xpath->query($query);
        if ($elements === false) {
            return;
        }
        foreach ($elements as $element) {
            if (!$element instanceof \DOMElement) {
                continue;
            }
            $location = $this->getChildValue($xpath, $element, 'loc');
            $url = $location === '' ? null : $this->resolveUrl($baseUri, $location);
            if ($url !== null) {
                yield [$url, $element];
            }
        }
    }

    private function getPriority(\DOMXPath $xpath, \DOMElement $element): ?float
    {
        $priority = $this->getChildValue($xpath, $element, 'priority');
        return is_numeric($priority) ? (float) $priority : null;
    }

    private function getChildValue(\DOMXPath $xpath, \DOMElement $element, string $name): string
    {
        $value = $xpath->evaluate(sprintf('string(*[local-name()="%s"])', $name), $element);
        return is_string($value) ? trim($value) : '';
    }

    private function resolveUrl(Uri $baseUri, string $location): ?string
    {
        try {
            return (string) UriResolver::resolve($baseUri, new Uri($location));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}
