<?php

declare(strict_types=1);

namespace AOE\Crawler\Value;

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
 * A URL of a configuration, as listed in the backend module and by `crawler:buildQueue`
 *
 * @internal
 */
final readonly class UrlListEntry
{
    private function __construct(
        public string $url,
        public UrlListEntryStatus $status,
        public ?int $scheduledTime,
    ) {
    }

    /**
     * A URL that is new in the run, scheduled to the given time
     */
    public static function scheduled(string $url, int $scheduledTime): self
    {
        return new self($url, UrlListEntryStatus::Scheduled, $scheduledTime);
    }

    /**
     * A URL that is new in the run, but an equal entry is already in the queue
     */
    public static function alreadyInQueue(string $url, int $scheduledTime): self
    {
        return new self($url, UrlListEntryStatus::AlreadyInQueue, $scheduledTime);
    }

    /**
     * A URL that an earlier configuration of the run already added, so it is not added again
     */
    public static function alreadyInRun(string $url): self
    {
        return new self($url, UrlListEntryStatus::AlreadyInRun, null);
    }

    /**
     * The XML sitemap of a sitemap configuration, read when the queue is processed, see SitemapCallback
     */
    public static function sitemap(string $sitemapUrl, int $scheduledTime): self
    {
        return new self($sitemapUrl, UrlListEntryStatus::Sitemap, $scheduledTime);
    }

    public function isSitemap(): bool
    {
        return $this->status === UrlListEntryStatus::Sitemap;
    }

    public function isAlreadyInQueue(): bool
    {
        return $this->status === UrlListEntryStatus::AlreadyInQueue;
    }

    public function isAlreadyInRun(): bool
    {
        return $this->status === UrlListEntryStatus::AlreadyInRun;
    }
}
