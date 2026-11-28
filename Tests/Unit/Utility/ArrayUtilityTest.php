<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Utility;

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

use AOE\Crawler\Utility\ArrayUtility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(ArrayUtility::class)]
class ArrayUtilityTest extends UnitTestCase
{
    #[Test]
    #[DataProvider('getIntDataProvider')]
    public function getIntReturnsNumericValuesAsIntAndTheDefaultOtherwise(mixed $value, int $expected): void
    {
        self::assertSame($expected, ArrayUtility::getInt([
            'key' => $value,
        ], 'key', 42));
    }

    public static function getIntDataProvider(): iterable
    {
        yield 'int' => [7, 7];
        yield 'zero' => [0, 0];
        yield 'negative int' => [-3, -3];
        yield 'numeric string' => ['12', 12];
        yield 'float' => [1.9, 1];
        yield 'float string' => ['2.5', 2];
        yield 'non-numeric string' => ['abc', 42];
        yield 'empty string' => ['', 42];
        yield 'true' => [true, 42];
        yield 'null' => [null, 42];
        yield 'array' => [[1], 42];
    }

    #[Test]
    public function getIntReturnsTheDefaultForMissingKeys(): void
    {
        self::assertSame(42, ArrayUtility::getInt([], 'key', 42));
        self::assertSame(0, ArrayUtility::getInt([], 'key'));
    }

    #[Test]
    #[DataProvider('getStringDataProvider')]
    public function getStringReturnsScalarValuesAsStringAndTheDefaultOtherwise(mixed $value, string $expected): void
    {
        self::assertSame($expected, ArrayUtility::getString([
            'key' => $value,
        ], 'key', 'default'));
    }

    public static function getStringDataProvider(): iterable
    {
        yield 'string' => ['value', 'value'];
        yield 'empty string' => ['', ''];
        yield 'int' => [7, '7'];
        yield 'float' => [1.5, '1.5'];
        yield 'true' => [true, '1'];
        yield 'false' => [false, ''];
        yield 'null' => [null, 'default'];
        yield 'array' => [['value'], 'default'];
    }

    #[Test]
    public function getStringReturnsTheDefaultForMissingKeys(): void
    {
        self::assertSame('default', ArrayUtility::getString([], 'key', 'default'));
        self::assertSame('', ArrayUtility::getString([], 'key'));
    }

    #[Test]
    #[DataProvider('getBoolDataProvider')]
    public function getBoolReturnsScalarValuesAsBoolAndTheDefaultOtherwise(
        mixed $value,
        bool $default,
        bool $expected
    ): void {
        self::assertSame($expected, ArrayUtility::getBool([
            'key' => $value,
        ], 'key', $default));
    }

    public static function getBoolDataProvider(): iterable
    {
        yield 'true' => [true, false, true];
        yield 'false' => [false, true, false];
        yield 'one' => [1, false, true];
        yield 'zero' => [0, true, false];
        yield 'string one' => ['1', false, true];
        yield 'string zero' => ['0', true, false];
        yield 'empty string' => ['', true, false];
        yield 'null' => [null, true, true];
        yield 'array' => [[1], true, true];
    }

    #[Test]
    public function getBoolReturnsTheDefaultForMissingKeys(): void
    {
        self::assertTrue(ArrayUtility::getBool([], 'key', true));
        self::assertFalse(ArrayUtility::getBool([], 'key'));
    }

    #[Test]
    public function getArrayReturnsArrayValuesAndAnEmptyArrayOtherwise(): void
    {
        self::assertSame([
            'a' => 1,
        ], ArrayUtility::getArray([
            'key' => [
                'a' => 1,
            ],
        ], 'key'));
        self::assertSame([], ArrayUtility::getArray([
            'key' => 'value',
        ], 'key'));
        self::assertSame([], ArrayUtility::getArray([
            'key' => null,
        ], 'key'));
        self::assertSame([], ArrayUtility::getArray([], 'key'));
    }

    #[Test]
    public function getStringListReturnsTheScalarItemsAsListOfStrings(): void
    {
        self::assertSame(
            ['first', '2', '1', '1.5'],
            ArrayUtility::getStringList([
                'key' => [
                    'a' => 'first',
                    'b' => 2,
                    'c' => null,
                    'd' => true,
                    'e' => ['nested'],
                    'f' => 1.5,
                ],
            ], 'key')
        );
    }

    #[Test]
    public function getStringListReturnsAnEmptyListForNonArrayValues(): void
    {
        self::assertSame([], ArrayUtility::getStringList([
            'key' => 'value',
        ], 'key'));
        self::assertSame([], ArrayUtility::getStringList([], 'key'));
    }
}
