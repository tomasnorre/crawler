<?php

declare(strict_types=1);

namespace AOE\Crawler\Event;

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
 * Why URLs were added to the queue, see InvokeQueueChangeEvent
 *
 * @psalm-api part of the PSR-14 event InvokeQueueChangeEvent
 */
enum QueueChangeReason: string
{
    /**
     * A backend user added URLs in the backend module "Start Crawling"
     */
    case BackendModule = 'crawler_gui_submit_reason';

    /**
     * The command crawler:buildQueue added URLs
     */
    case Command = 'crawler_cli_submit_reason';
}
