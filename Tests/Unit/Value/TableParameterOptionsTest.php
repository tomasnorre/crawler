<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Value;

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

use AOE\Crawler\Value\TableParameterOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(TableParameterOptions::class)]
final class TableParameterOptionsTest extends UnitTestCase
{
    #[Test]
    public function fromStringUsesDefaultsForOptionsNotGiven(): void
    {
        self::assertEquals(
            new TableParameterOptions(
                table: 'tt_content',
                recursiveDepth: 0,
                fieldName: 'uid',
                pageUidFieldName: 'pid',
                where: '',
                additionalTables: [],
                onlyDefaultLanguageRecords: false,
            ),
            TableParameterOptions::fromString('_TABLE:tt_content')
        );
    }

    #[Test]
    public function fromStringReadsAllOptions(): void
    {
        self::assertEquals(
            new TableParameterOptions(
                table: 'tx_news',
                storagePageUid: 12,
                recursiveDepth: 2,
                fieldName: 'path_segment',
                pageUidFieldName: 'storage',
                where: 'hidden = 0',
                additionalTables: ['sys_category', 'sys_category_record_mm'],
                onlyDefaultLanguageRecords: true,
            ),
            TableParameterOptions::fromString(
                ' _TABLE: tx_news ; _FIELD:path_segment; _PID:12; _RECURSIVE:2; _PIDFIELD: storage ;'
                . ' _WHERE:hidden = 0; _ADDTABLE:sys_category, ,sys_category_record_mm,; _ENABLELANG:1 '
            )
        );
    }

    #[Test]
    public function fromStringUsesTheLastValueOfAnOptionGivenTwice(): void
    {
        self::assertSame(
            'second',
            TableParameterOptions::fromString('_TABLE:tt_content; _FIELD:first; _FIELD:second')->fieldName
        );
    }

    #[Test]
    public function fromStringIgnoresUnknownOptions(): void
    {
        self::assertEquals(
            new TableParameterOptions('tt_content'),
            TableParameterOptions::fromString('_TABLE:tt_content; _UNKNOWN:1; ; hidden')
        );
    }

    #[Test]
    public function fromStringUsesUidForAnEmptyField(): void
    {
        self::assertSame('uid', TableParameterOptions::fromString('_TABLE:tt_content; _FIELD:')->fieldName);
    }

    #[Test]
    public function fromStringReadsAnEmptyPidAsRootPage(): void
    {
        self::assertSame(0, TableParameterOptions::fromString('_TABLE:tt_content; _PID:')->storagePageUid);
    }

    /**
     * Options without a colon have no value: the defaults are used, not an empty value
     */
    #[Test]
    public function fromStringUsesDefaultsForOptionsWithoutValue(): void
    {
        self::assertEquals(
            new TableParameterOptions('tt_content'),
            TableParameterOptions::fromString(
                '_TABLE:tt_content; _PID; _RECURSIVE; _FIELD; _PIDFIELD; _WHERE; _ADDTABLE; _ENABLELANG'
            )
        );
    }

    #[Test]
    public function fromStringReadsOptionsAfterAnOptionWithoutValue(): void
    {
        self::assertEquals(
            new TableParameterOptions('tt_content', storagePageUid: 12),
            TableParameterOptions::fromString('_TABLE:tt_content; _WHERE; _PID:12')
        );
    }

    /**
     * A repeated option without a colon must not remove the value given before,
     * fx. a _WHERE filter that excludes records from the crawl
     */
    #[Test]
    #[DataProvider('optionsGivenAgainWithoutValueDataProvider')]
    public function fromStringKeepsTheValueOfAnOptionGivenAgainWithoutValue(
        string $part,
        TableParameterOptions $expected
    ): void {
        self::assertEquals($expected, TableParameterOptions::fromString($part));
    }

    public static function optionsGivenAgainWithoutValueDataProvider(): iterable
    {
        yield 'Where' => [
            '_TABLE:tt_content; _WHERE:hidden = 0; _WHERE',
            new TableParameterOptions('tt_content', where: 'hidden = 0'),
        ];
        yield 'Pid' => [
            '_TABLE:tt_content; _PID:12; _PID',
            new TableParameterOptions('tt_content', storagePageUid: 12),
        ];
        yield 'Table' => ['_TABLE:tt_content; _TABLE', new TableParameterOptions('tt_content')];
    }

    /**
     * Only the first colon separates the option from its value, later colons belong to the value
     */
    #[Test]
    #[DataProvider('valuesWithColonsDataProvider')]
    public function fromStringKeepsTheColonsInTheValue(string $part, string $expectedWhere): void
    {
        self::assertSame($expectedWhere, TableParameterOptions::fromString($part)->where);
    }

    public static function valuesWithColonsDataProvider(): iterable
    {
        yield 'One colon' => ["_TABLE:tt_content; _WHERE:title = 'a:b'", "title = 'a:b'"];
        yield 'More than one colon' => [
            "_TABLE:tt_content; _WHERE:title = 'a:b:c' AND header = 'd:e'",
            "title = 'a:b:c' AND header = 'd:e'",
        ];
        yield 'Colon at the end' => ["_TABLE:tt_content; _WHERE:title = 'a:'", "title = 'a:'"];
    }

    #[DataProvider('onlyDefaultLanguageRecordsDataProvider')]
    #[Test]
    public function fromStringReadsEnableLangAsFlag(string $part, bool $expected): void
    {
        self::assertSame($expected, TableParameterOptions::fromString($part)->onlyDefaultLanguageRecords);
    }

    public static function onlyDefaultLanguageRecordsDataProvider(): iterable
    {
        yield 'Not given' => ['_TABLE:tt_content', false];
        yield 'Empty' => ['_TABLE:tt_content; _ENABLELANG:', false];
        yield 'Zero' => ['_TABLE:tt_content; _ENABLELANG:0', false];
        yield 'One' => ['_TABLE:tt_content; _ENABLELANG:1', true];
        yield 'Any other text' => ['_TABLE:tt_content; _ENABLELANG:yes', true];
    }

    #[Test]
    public function getStoragePageUidReturnsThePidOption(): void
    {
        self::assertSame(12, TableParameterOptions::fromString('_TABLE:tt_content; _PID:12')->getStoragePageUid(5));
    }

    #[Test]
    public function getStoragePageUidReturnsTheCrawledPageWithoutPidOption(): void
    {
        self::assertSame(5, TableParameterOptions::fromString('_TABLE:tt_content')->getStoragePageUid(5));
    }

    #[Test]
    public function getStoragePageUidReturnsTheRootPageForPidZero(): void
    {
        self::assertSame(0, TableParameterOptions::fromString('_TABLE:tt_content; _PID:0')->getStoragePageUid(5));
    }
}
