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
 * Reads values of an untyped array, fx. a database row or settings, with a fixed type.
 *
 * Missing values and values that cannot be converted to the type are replaced by the given default.
 *
 * @internal
 */
final readonly class TypedArray
{
    /**
     * @param array<array-key, mixed> $values
     */
    public function __construct(
        private array $values
    ) {
    }

    /**
     * Numeric values only, so "abc" and true don't silently become 0 and 1
     */
    public function getInt(string $key, int $default = 0): int
    {
        $value = $this->values[$key] ?? null;
        return is_numeric($value) ? (int) $value : $default;
    }

    public function getString(string $key, string $default = ''): string
    {
        $value = $this->values[$key] ?? null;
        return is_scalar($value) ? (string) $value : $default;
    }

    public function getBool(string $key, bool $default = false): bool
    {
        $value = $this->values[$key] ?? null;
        return is_scalar($value) ? (bool) $value : $default;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getArray(string $key): array
    {
        $value = $this->values[$key] ?? null;
        return is_array($value) ? $value : [];
    }

    /**
     * The scalar items of the array at the given key as strings, other items are skipped
     *
     * @return list<string>
     */
    public function getStringList(string $key): array
    {
        return array_values(array_map(strval(...), array_filter($this->getArray($key), is_scalar(...))));
    }
}
