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
 * The content of one XML sitemap: the URLs of a <urlset>, or the sitemaps of a <sitemapindex>.
 * Both hold the <loc> values as they are written in the sitemap, not yet resolved or checked.
 *
 * @internal
 */
final readonly class SitemapDocument
{
    /**
     * @param list<SitemapEntry> $entries
     * @param list<string> $sitemapLocations
     */
    public function __construct(
        public array $entries = [],
        public array $sitemapLocations = [],
    ) {
    }
}
