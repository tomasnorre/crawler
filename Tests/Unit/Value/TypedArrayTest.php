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

use AOE\Crawler\Value\TypedArray;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(TypedArray::class)]
final class TypedArrayTest extends UnitTestCase
{
    #[Test]
    #[DataProvider('getIntDataProvider')]
    public function getIntReturnsNumericValuesAsIntAndTheDefaultOtherwise(mixed $value, int $expected): void
    {
        self::assertSame($expected, (new TypedArray([
            'key' => $value,
        ]))->getInt('key', 42));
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
        self::assertSame(42, (new TypedArray([]))->getInt('key', 42));
        self::assertSame(0, (new TypedArray([]))->getInt('key'));
    }

    #[Test]
    #[DataProvider('getStringDataProvider')]
    public function getStringReturnsScalarValuesAsStringAndTheDefaultOtherwise(mixed $value, string $expected): void
    {
        self::assertSame($expected, (new TypedArray([
            'key' => $value,
        ]))->getString('key', 'default'));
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
        self::assertSame('default', (new TypedArray([]))->getString('key', 'default'));
        self::assertSame('', (new TypedArray([]))->getString('key'));
    }

    #[Test]
    #[DataProvider('getBoolDataProvider')]
    public function getBoolReturnsScalarValuesAsBoolAndTheDefaultOtherwise(
        mixed $value,
        bool $default,
        bool $expected
    ): void {
        self::assertSame($expected, (new TypedArray([
            'key' => $value,
        ]))->getBool('key', $default));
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
        self::assertTrue((new TypedArray([]))->getBool('key', true));
        self::assertFalse((new TypedArray([]))->getBool('key'));
    }

    #[Test]
    public function getArrayReturnsArrayValuesAndAnEmptyArrayOtherwise(): void
    {
        self::assertSame([
            'a' => 1,
        ], (new TypedArray([
            'key' => [
                'a' => 1,
            ],
        ]))->getArray('key'));
        self::assertSame([], (new TypedArray([
            'key' => 'value',
        ]))->getArray('key'));
        self::assertSame([], (new TypedArray([
            'key' => null,
        ]))->getArray('key'));
        self::assertSame([], (new TypedArray([]))->getArray('key'));
    }

    #[Test]
    public function getStringListReturnsTheScalarItemsAsListOfStrings(): void
    {
        self::assertSame(
            ['first', '2', '1', '1.5'],
            (new TypedArray([
                'key' => [
                    'a' => 'first',
                    'b' => 2,
                    'c' => null,
                    'd' => true,
                    'e' => ['nested'],
                    'f' => 1.5,
                ],
            ]))->getStringList('key')
        );
    }

    #[Test]
    public function getStringListReturnsAnEmptyListForNonArrayValues(): void
    {
        self::assertSame([], (new TypedArray([
            'key' => 'value',
        ]))->getStringList('key'));
        self::assertSame([], (new TypedArray([]))->getStringList('key'));
    }
}
