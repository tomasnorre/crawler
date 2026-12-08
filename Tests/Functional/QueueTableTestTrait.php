<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional;

/*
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
 * Reads the crawler queue table directly, so tests can check what ended up in the queue
 */
trait QueueTableTestTrait
{
    /**
     * @return list<array<string, mixed>>
     */
    protected function findAllQueueEntries(): array
    {
        return $this->getConnectionPool()
            ->getConnectionForTable('tx_crawler_queue')
            ->select(['*'], 'tx_crawler_queue')
            ->fetchAllAssociative();
    }
}
