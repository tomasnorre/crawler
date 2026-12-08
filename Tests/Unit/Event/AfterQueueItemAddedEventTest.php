<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Event;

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

use AOE\Crawler\Event\AfterQueueItemAddedEvent;
use AOE\Crawler\Value\CrawlResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(AfterQueueItemAddedEvent::class)]
final class AfterQueueItemAddedEventTest extends UnitTestCase
{
    #[Test]
    public function returnsTheQueueIdAndTheCrawlResult(): void
    {
        $crawlResult = CrawlResult::fromContent([
            'vars' => [],
        ]);

        $subject = new AfterQueueItemAddedEvent(12, $crawlResult);

        self::assertSame(12, $subject->getQueueId());
        self::assertSame($crawlResult, $subject->getCrawlResult());
    }

    #[Test]
    public function setCrawlResultReplacesTheCrawlResult(): void
    {
        $changedCrawlResult = CrawlResult::error('Changed by a listener');
        $subject = new AfterQueueItemAddedEvent(12, CrawlResult::fromContent([]));

        $subject->setCrawlResult($changedCrawlResult);

        self::assertSame($changedCrawlResult, $subject->getCrawlResult());
    }
}
