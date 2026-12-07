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

/**
 * Dispatched before URLs are added to the queue, by the backend module "Start Crawling" or crawler:buildQueue
 *
 * @internal since v12.0.0
 *
 * @psalm-api PSR-14 event for integrators
 */
final readonly class InvokeQueueChangeEvent
{
    public function __construct(
        private QueueChangeReason $reason,
        private string $reasonDetailedText = '',
    ) {
    }

    public function getReason(): QueueChangeReason
    {
        return $this->reason;
    }

    /**
     * The value of the reason, fx. "crawler_cli_submit_reason"
     */
    public function getReasonText(): string
    {
        return $this->reason->value;
    }

    public function getReasonDetailedText(): string
    {
        return $this->reasonDetailedText;
    }
}
