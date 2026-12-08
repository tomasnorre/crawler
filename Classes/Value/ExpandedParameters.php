<?php

declare(strict_types=1);

namespace AOE\Crawler\Value;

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

/**
 * The parameters of a crawler configuration with the values they are expanded to,
 * every combination of these values is one URL
 *
 * @internal
 *
 * @psalm-api Read by Resources/Private/Partials/Backend/ExpandedParameters.html
 */
final readonly class ExpandedParameters
{
    /**
     * @param list<ExpandedParameter> $parameters
     */
    public function __construct(
        public array $parameters = [],
    ) {
    }

    /**
     * @param array<array-key, array<array-key, mixed>> $expandedParameters The values of each parameter, fx. ['L' => [0, 1]]
     */
    public static function fromArray(array $expandedParameters): self
    {
        $parameters = [];
        foreach ($expandedParameters as $name => $values) {
            $parameters[] = new ExpandedParameter((string) $name, self::toStrings($values));
        }
        return new self($parameters);
    }

    /**
     * @param array<array-key, mixed> $values
     * @return list<string>
     */
    private static function toStrings(array $values): array
    {
        $strings = [];
        foreach ($values as $value) {
            $strings[] = is_scalar($value) ? (string) $value : '';
        }
        return $strings;
    }

    /**
     * The number of value combinations, which is 1 if there are no parameters.
     * A float if the number is larger than PHP_INT_MAX, so the backend module can still show it.
     */
    public function getCombinationCount(): int|float
    {
        // Not array_product(): on PHP 8.2 it returns a negative number when the product is too large for an integer
        $combinationCount = 1;
        foreach ($this->parameters as $parameter) {
            $combinationCount = $this->multiply($combinationCount, $parameter->getValueCount());
        }
        return $combinationCount;
    }

    /**
     * Above PHP_INT_MAX, PHP continues the multiplication with a float
     */
    private function multiply(int|float $product, int $factor): int|float
    {
        return $product * $factor;
    }
}
