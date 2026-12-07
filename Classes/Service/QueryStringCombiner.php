<?php

declare(strict_types=1);

namespace AOE\Crawler\Service;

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
 * Combines the values of query parameters into query strings, one for every combination of values.
 *
 * Not final, so tests of its users can replace it and check what they combine.
 *
 * @internal
 */
class QueryStringCombiner
{
    /**
     * Appends every combination of the parameter values to the base query string, fx. "?id=5" with
     * ['L' => [0, 1], 'S' => ['CRAWL']] gives "?id=5&L=0&S=CRAWL" and "?id=5&L=1&S=CRAWL".
     * Empty values add no parameter. The number of query strings is limited to the maximum.
     *
     * @param array<array-key, array<array-key, mixed>> $valuesByParameterName The output of ParameterExpander::expand()
     * @return list<string>
     */
    public function combine(string $baseQueryString, array $valuesByParameterName, int $maximum = 10): array
    {
        $queryStrings = [$baseQueryString];
        foreach ($valuesByParameterName as $parameterName => $values) {
            $queryStrings = $this->appendParameter($queryStrings, (string) $parameterName, $values, $maximum);
        }
        return $queryStrings;
    }

    /**
     * Appends each value of the parameter to each of the query strings
     *
     * @param list<string> $queryStrings
     * @param array<array-key, mixed> $values
     * @return list<string>
     */
    private function appendParameter(array $queryStrings, string $parameterName, array $values, int $maximum): array
    {
        $combinedQueryStrings = [];
        foreach ($queryStrings as $queryString) {
            foreach ($values as $value) {
                if (count($combinedQueryStrings) >= $maximum) {
                    return $combinedQueryStrings;
                }
                $combinedQueryStrings[] = $queryString . $this->buildQueryParameter($parameterName, (string) $value);
            }
        }
        return $combinedQueryStrings;
    }

    /**
     * Returns the query parameter to append to a query string, or an empty string for an empty value
     */
    private function buildQueryParameter(string $name, string $value): string
    {
        if ($value === '') {
            return '';
        }
        return '&' . rawurlencode($name) . '=' . rawurlencode($value);
    }
}
