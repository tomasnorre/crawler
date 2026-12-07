<?php

declare(strict_types=1);

namespace AOE\Crawler\Controller\Backend\Value;

/*
 * (c) 2025 Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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
use Psr\Http\Message\ServerRequestInterface;

/**
 * Reads values of a backend module request with a fixed type, from the parsed body if it has the key, from the
 * query parameters otherwise.
 *
 * Missing values and values that cannot be converted to the type are replaced by the given default.
 *
 * @internal
 */
final readonly class TypedRequest
{
    public function __construct(
        private ServerRequestInterface $request
    ) {
    }

    public function getInt(string $key, int $default = 0): int
    {
        return (new TypedArray($this->getParametersFor($key)))->getInt($key, $default);
    }

    /**
     * Any non-empty value is true, fx. the "1" of a checkbox or the label of a submit button
     */
    public function getBool(string $key): bool
    {
        return !empty($this->getValue($key));
    }

    public function getString(string $key, string $default = ''): string
    {
        return (new TypedArray($this->getParametersFor($key)))->getString($key, $default);
    }

    /**
     * Arrays as they are, strings are decoded as JSON
     *
     * @return array<array-key, mixed>
     */
    public function getArray(string $key): array
    {
        $value = $this->getValue($key);
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    private function getValue(string $key): mixed
    {
        return $this->getParametersFor($key)[$key] ?? null;
    }

    /**
     * The parsed body if it has the key, the query parameters otherwise
     *
     * @return array<array-key, mixed>
     */
    private function getParametersFor(string $key): array
    {
        $body = $this->request->getParsedBody();

        return is_array($body) && isset($body[$key]) ? $body : $this->request->getQueryParams();
    }
}
