<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Command;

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

use AOE\Crawler\Command\BuildQueueMode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(BuildQueueMode::class)]
final class BuildQueueModeTest extends UnitTestCase
{
    #[DataProvider('optionDataProvider')]
    #[Test]
    public function fromOptionReadsTheModeAndListsTheUrlsForUnknownModes(string $option, BuildQueueMode $expected): void
    {
        self::assertSame($expected, BuildQueueMode::fromOption($option));
    }

    public static function optionDataProvider(): iterable
    {
        yield 'url' => ['url', BuildQueueMode::Url];
        yield 'queue' => ['queue', BuildQueueMode::Queue];
        yield 'exec' => ['exec', BuildQueueMode::Exec];
        yield 'list' => ['list', BuildQueueMode::List];
        yield 'unknown mode' => ['download', BuildQueueMode::List];
        yield 'empty mode' => ['', BuildQueueMode::List];
        yield 'modes are case sensitive' => ['EXEC', BuildQueueMode::List];
    }

    #[DataProvider('modeDataProvider')]
    #[Test]
    public function modeDecidesWhatHappensWithTheUrls(
        BuildQueueMode $mode,
        bool $isAddingToQueue,
        bool $isCollectingDownloadUrls,
        bool $isCrawlingRightAway
    ): void {
        self::assertSame($isAddingToQueue, $mode->isAddingToQueue());
        self::assertSame($isCollectingDownloadUrls, $mode->isCollectingDownloadUrls());
        self::assertSame($isCrawlingRightAway, $mode->isCrawlingRightAway());
    }

    public static function modeDataProvider(): iterable
    {
        yield 'url' => [BuildQueueMode::Url, false, true, false];
        yield 'queue' => [BuildQueueMode::Queue, true, false, false];
        yield 'exec' => [BuildQueueMode::Exec, true, false, true];
        yield 'list' => [BuildQueueMode::List, false, false, false];
    }
}
