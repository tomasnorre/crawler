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
 * The URLs read from an XML sitemap and its sub-sitemaps, without duplicates, and the errors while reading them
 *
 * @internal
 */
final class SitemapReadResult
{
    /**
     * @var array<string, SitemapEntry>
     */
    private array $entries = [];

    /**
     * @var list<string>
     */
    private array $errors = [];

    /**
     * @var array<string, string>
     */
    private array $readSitemaps = [];

    private int $skippedUrlCount = 0;

    /**
     * Marks the sitemap as read, returns false if it was read before
     */
    public function markSitemapRead(string $sitemapUrl): bool
    {
        if (isset($this->readSitemaps[$sitemapUrl])) {
            return false;
        }
        $this->readSitemaps[$sitemapUrl] = $sitemapUrl;
        return true;
    }

    /**
     * Adds the entry, unless an entry with the same URL was added before, which is kept with its priority
     */
    public function addEntry(SitemapEntry $entry): void
    {
        $this->entries[$entry->url] ??= $entry;
    }

    /**
     * Counts a URL of a sitemap that is not allowed, see SitemapLocationPolicy
     */
    public function addSkippedUrl(): void
    {
        $this->skippedUrlCount++;
    }

    public function getSkippedUrlCount(): int
    {
        return $this->skippedUrlCount;
    }

    public function addError(string $error): void
    {
        $this->errors[] = $error;
    }

    /**
     * @return list<SitemapEntry>
     */
    public function getEntries(): array
    {
        return array_values($this->entries);
    }

    /**
     * @return list<string>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
