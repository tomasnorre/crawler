<?php

declare(strict_types=1);

namespace AOE\Crawler\Event;

/*
 * (c) 2021 Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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

use AOE\Crawler\Value\CrawlResult;

/**
 * Dispatched after a queue entry is crawled, before its result is saved.
 * Listeners can replace the result that is saved with setCrawlResult().
 *
 * @internal since v12.0.0
 *
 * @psalm-api PSR-14 event for integrators
 */
final class AfterQueueItemAddedEvent
{
    public function __construct(
        private readonly int $queueId,
        private CrawlResult $crawlResult,
    ) {
    }

    public function getQueueId(): int
    {
        return $this->queueId;
    }

    public function getCrawlResult(): CrawlResult
    {
        return $this->crawlResult;
    }

    public function setCrawlResult(CrawlResult $crawlResult): void
    {
        $this->crawlResult = $crawlResult;
    }
}
