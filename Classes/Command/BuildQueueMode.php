<?php

declare(strict_types=1);

namespace AOE\Crawler\Command;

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
 * The output modes of crawler:buildQueue, given with --mode
 *
 * @internal
 */
enum BuildQueueMode: string
{
    /**
     * Lists the URLs, so wget or another tool can download them
     */
    case Url = 'url';

    /**
     * Adds the URLs to the queue, to be crawled by "typo3 messenger:consume crawler_high crawler crawler_low"
     */
    case Queue = 'queue';

    /**
     * Crawls the URLs right away
     */
    case Exec = 'exec';

    /**
     * Only lists the URLs that would be crawled
     */
    case List = 'list';

    /**
     * Modes the command doesn't know only list the URLs
     */
    public static function fromOption(string $mode): self
    {
        return self::tryFrom($mode) ?? self::List;
    }

    public function isAddingToQueue(): bool
    {
        return $this === self::Queue || $this === self::Exec;
    }

    public function isCollectingDownloadUrls(): bool
    {
        return $this === self::Url;
    }

    /**
     * The entries are crawled right away, instead of being added to the queue first
     */
    public function isCrawlingRightAway(): bool
    {
        return $this === self::Exec;
    }
}
