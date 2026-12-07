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

/**
 * Parses an XML sitemap, see https://www.sitemaps.org/protocol.html
 *
 * The <loc> values are returned as they are written. The SitemapReader resolves relative ones, like the ones
 * TYPO3 renders for a site without host in its base, and checks them with the SitemapLocationPolicy.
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

        $entries = [];
        foreach ($this->findElements($xpath, self::URL_QUERY) as $element) {
            $entries[] = new SitemapEntry(
                $this->getChildValue($xpath, $element, 'loc'),
                $this->getPriority($xpath, $element)
            );
        }

        $sitemapLocations = [];
        foreach ($this->findElements($xpath, self::SITEMAP_QUERY) as $element) {
            $sitemapLocations[] = $this->getChildValue($xpath, $element, 'loc');
        }

        return new SitemapDocument($entries, $sitemapLocations);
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
     * @return \Generator<int, \DOMElement>
     */
    private function findElements(\DOMXPath $xpath, string $query): \Generator
    {
        $elements = $xpath->query($query);
        if ($elements === false) {
            return;
        }
        foreach ($elements as $element) {
            if ($element instanceof \DOMElement) {
                yield $element;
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
}
