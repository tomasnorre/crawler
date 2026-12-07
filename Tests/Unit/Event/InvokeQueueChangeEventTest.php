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

use AOE\Crawler\Event\InvokeQueueChangeEvent;
use AOE\Crawler\Event\QueueChangeReason;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(InvokeQueueChangeEvent::class)]
final class InvokeQueueChangeEventTest extends UnitTestCase
{
    #[Test]
    public function givesTheReasonAndItsDetailedText(): void
    {
        $event = new InvokeQueueChangeEvent(QueueChangeReason::Command, 'More detailed text');

        self::assertSame(QueueChangeReason::Command, $event->getReason());
        self::assertSame('crawler_cli_submit_reason', $event->getReasonText());
        self::assertSame('More detailed text', $event->getReasonDetailedText());
    }

    #[Test]
    public function reasonTextOfTheBackendModuleIsUnchanged(): void
    {
        $event = new InvokeQueueChangeEvent(QueueChangeReason::BackendModule);

        self::assertSame('crawler_gui_submit_reason', $event->getReasonText());
        self::assertSame('', $event->getReasonDetailedText());
    }
}
