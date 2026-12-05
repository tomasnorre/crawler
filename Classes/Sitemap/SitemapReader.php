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

use GuzzleHttp\Exception\GuzzleException;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Reads the URLs of an XML sitemap. The sitemaps of a sitemap index, like the one of EXT:seo, are read as well.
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
        private RequestFactory $requestFactory,
        private SitemapParser $sitemapParser,
    ) {
    }

    public function read(string $sitemapUrl): SitemapReadResult
    {
        $result = new SitemapReadResult();
        $this->readSitemap($sitemapUrl, 0, $result);
        return $result;
    }

    private function readSitemap(string $sitemapUrl, int $depth, SitemapReadResult $result): void
    {
        if (!$result->markSitemapRead($sitemapUrl)) {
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

        $xml = $this->fetch($sitemapUrl, $result);
        if ($xml === null) {
            return;
        }
        try {
            $document = $this->sitemapParser->parse($xml, $sitemapUrl);
        } catch (\UnexpectedValueException $exception) {
            $result->addError($sitemapUrl . ': ' . $exception->getMessage());
            return;
        }

        foreach ($document->entries as $entry) {
            $result->addEntry($entry);
        }
        foreach ($document->sitemapUrls as $subSitemapUrl) {
            $this->readSitemap($subSitemapUrl, $depth + 1, $result);
        }
    }

    /**
     * The content of the sitemap, or null if it can't be fetched, which is added as error to the result
     */
    private function fetch(string $sitemapUrl, SitemapReadResult $result): ?string
    {
        try {
            $response = $this->requestFactory->request($sitemapUrl, 'GET', [
                'http_errors' => false,
                'headers' => [
                    'Accept' => 'application/xml, text/xml',
                ],
            ]);
        } catch (GuzzleException $exception) {
            $result->addError($sitemapUrl . ': ' . $exception->getMessage());
            return null;
        }

        if ($response->getStatusCode() !== 200) {
            $result->addError(sprintf(
                '%s: HTTP status %d %s',
                $sitemapUrl,
                $response->getStatusCode(),
                $response->getReasonPhrase()
            ));
            return null;
        }
        return (string) $response->getBody();
    }
}
