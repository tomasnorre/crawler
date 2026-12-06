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

use AOE\Crawler\Queue\CrawlPriority;

/**
 * A URL of an XML sitemap with its optional <priority>
 *
 * @internal
 */
final readonly class SitemapEntry
{
    public function __construct(
        public string $url,
        public ?float $priority = null,
    ) {
    }

    /**
     * The priority to crawl the URL with, null to use the priority of its page
     */
    public function getCrawlPriority(): ?CrawlPriority
    {
        if ($this->priority === null) {
            return null;
        }
        return CrawlPriority::fromSitemapPriority($this->priority);
    }
}
