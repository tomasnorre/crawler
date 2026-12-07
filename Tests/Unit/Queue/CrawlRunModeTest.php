<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Queue;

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

use AOE\Crawler\Queue\CrawlRunMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(CrawlRunMode::class)]
final class CrawlRunModeTest extends UnitTestCase
{
    #[DataProvider('modeDataProvider')]
    #[Test]
    public function isCreatingQueueEntriesOnlyForModesThatAddToTheQueueOrCollectQueueEntries(
        CrawlRunMode $mode,
        bool $expected
    ): void {
        self::assertSame($expected, $mode->isCreatingQueueEntries());
    }

    public static function modeDataProvider(): iterable
    {
        yield 'List URLs' => [CrawlRunMode::ListUrls, false];
        yield 'Add to queue' => [CrawlRunMode::AddToQueue, true];
        yield 'Collect queue entries' => [CrawlRunMode::CollectQueueEntries, true];
        yield 'Collect download URLs' => [CrawlRunMode::CollectDownloadUrls, false];
    }
}
