<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Service;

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

use AOE\Crawler\Service\QueryStringCombiner;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(QueryStringCombiner::class)]
final class QueryStringCombinerTest extends UnitTestCase
{
    #[DataProvider('combineDataProvider')]
    #[Test]
    public function combineAppendsEveryCombinationOfValues(array $valuesByParameterName, array $expected): void
    {
        self::assertSame($expected, (new QueryStringCombiner())->combine('?id=10', $valuesByParameterName));
    }

    public static function combineDataProvider(): iterable
    {
        yield 'No parameters' => [
            'valuesByParameterName' => [],
            'expected' => ['?id=10'],
        ];
        yield 'Parameter without values' => [
            'valuesByParameterName' => [
                'L' => [],
                'S' => ['CRAWL'],
            ],
            'expected' => [],
        ];
        yield 'Every combination of two parameters' => [
            'valuesByParameterName' => [
                'L' => [0, 1],
                'S' => ['CRAWL', 'INDEX'],
            ],
            'expected' => ['?id=10&L=0&S=CRAWL', '?id=10&L=0&S=INDEX', '?id=10&L=1&S=CRAWL', '?id=10&L=1&S=INDEX'],
        ];
        yield 'Exactly the default maximum of 10' => [
            'valuesByParameterName' => [
                'L' => [0, 1],
                'page' => [1, 2, 3, 4, 5],
            ],
            'expected' => [
                '?id=10&L=0&page=1',
                '?id=10&L=0&page=2',
                '?id=10&L=0&page=3',
                '?id=10&L=0&page=4',
                '?id=10&L=0&page=5',
                '?id=10&L=1&page=1',
                '?id=10&L=1&page=2',
                '?id=10&L=1&page=3',
                '?id=10&L=1&page=4',
                '?id=10&L=1&page=5',
            ],
        ];
        yield 'More than the default maximum of 10' => [
            'valuesByParameterName' => [
                'L' => [0, 1, 2],
                'page' => [1, 2, 3, 4, 5],
            ],
            'expected' => [
                '?id=10&L=0&page=1',
                '?id=10&L=0&page=2',
                '?id=10&L=0&page=3',
                '?id=10&L=0&page=4',
                '?id=10&L=0&page=5',
                '?id=10&L=1&page=1',
                '?id=10&L=1&page=2',
                '?id=10&L=1&page=3',
                '?id=10&L=1&page=4',
                '?id=10&L=1&page=5',
            ],
        ];
    }

    #[Test]
    public function combineEncodesParametersAndSkipsEmptyValues(): void
    {
        self::assertSame(
            ['?id=1&0=a%20b&tx%5Bpage%5D=1', '?id=1&0=a%20b', '?id=1&tx%5Bpage%5D=1', '?id=1'],
            (new QueryStringCombiner())->combine('?id=1', [
                0 => ['a b', ''],
                'tx[page]' => [1, ''],
            ])
        );
    }

    #[Test]
    public function combineLimitsTheNumberOfQueryStringsToTheGivenMaximum(): void
    {
        self::assertSame(
            ['?id=1&L=0', '?id=1&L=1', '?id=1&L=2'],
            (new QueryStringCombiner())->combine('?id=1', [
                'L' => [0, 1, 2, 3],
            ], 3)
        );
    }
}
