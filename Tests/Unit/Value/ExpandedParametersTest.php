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

use AOE\Crawler\Value\ExpandedParameter;
use AOE\Crawler\Value\ExpandedParameters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(ExpandedParameters::class)]
#[CoversClass(ExpandedParameter::class)]
final class ExpandedParametersTest extends UnitTestCase
{
    #[Test]
    public function fromArrayCreatesOneParameterPerName(): void
    {
        $expandedParameters = ExpandedParameters::fromArray([
            'L' => [0, 1],
            'tx_news[news]' => [
                'first' => 'a',
                'second' => 'b',
                'third' => 'c',
            ],
            7 => [],
        ]);

        self::assertEquals(
            [
                new ExpandedParameter('L', ['0', '1']),
                new ExpandedParameter('tx_news[news]', ['a', 'b', 'c']),
                new ExpandedParameter('7', []),
            ],
            $expandedParameters->parameters
        );
    }

    #[Test]
    public function fromArrayKeepsValuesAsStrings(): void
    {
        $expandedParameters = ExpandedParameters::fromArray([
            'L' => [1, 2.5, true, '<b>', ['nested']],
        ]);

        self::assertSame(['1', '2.5', '1', '<b>', ''], $expandedParameters->parameters[0]->values);
    }

    #[Test]
    public function getCombinationCountMultipliesTheValueCounts(): void
    {
        $expandedParameters = new ExpandedParameters([
            new ExpandedParameter('L', ['0', '1']),
            new ExpandedParameter('S', ['a', 'b', 'c']),
        ]);

        self::assertSame(6, $expandedParameters->getCombinationCount());
    }

    #[Test]
    public function getCombinationCountIsAFloatIfItIsLargerThanTheIntegerRange(): void
    {
        $parameters = [];
        for ($parameterNumber = 0; $parameterNumber < 64; $parameterNumber++) {
            $parameters[] = new ExpandedParameter('p' . $parameterNumber, ['0', '1']);
        }

        self::assertSame(2.0 ** 64, (new ExpandedParameters($parameters))->getCombinationCount());
    }

    #[Test]
    public function getCombinationCountIsOneWithoutParameters(): void
    {
        self::assertSame(1, (new ExpandedParameters())->getCombinationCount());
    }

    #[Test]
    public function getValueCountCountsTheValues(): void
    {
        self::assertSame(3, (new ExpandedParameter('S', ['a', 'b', 'c']))->getValueCount());
        self::assertSame(0, (new ExpandedParameter('S', []))->getValueCount());
    }
}
