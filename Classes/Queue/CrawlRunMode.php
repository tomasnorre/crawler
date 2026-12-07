<?php

declare(strict_types=1);

namespace AOE\Crawler\Queue;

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
 * What a CrawlRun does with the URLs of the crawler configurations
 *
 * @internal
 */
enum CrawlRunMode
{
    /**
     * Only lists the URLs
     */
    case ListUrls;

    /**
     * Adds the URLs to the queue, unless an equal entry is already queued
     */
    case AddToQueue;

    /**
     * Collects the queue entries of the URLs without storing them, so they can be crawled right away
     */
    case CollectQueueEntries;

    /**
     * Collects the URLs, so they can be downloaded as a list
     */
    case CollectDownloadUrls;

    /**
     * True if the run creates queue entries, stored in the queue or only collected
     */
    public function isCreatingQueueEntries(): bool
    {
        return $this === self::AddToQueue || $this === self::CollectQueueEntries;
    }
}
