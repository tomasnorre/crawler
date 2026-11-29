<?php

declare(strict_types=1);

namespace AOE\Crawler\Controller\Backend\Helper;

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

use AOE\Crawler\Utility\ArrayUtility;
use Psr\Http\Message\ServerRequestInterface;

/**
 * @internal since 12.0.10
 */
final class RequestHelper
{
    public static function getIntFromRequest(ServerRequestInterface $request, string $key, int $default = 0): int
    {
        return ArrayUtility::getInt(self::getParameters($request, $key), $key, $default);
    }

    public static function getBoolFromRequest(ServerRequestInterface $request, string $key): bool
    {
        return !empty(self::getValue($request, $key));
    }

    public static function getStringFromRequest(
        ServerRequestInterface $request,
        string $key,
        string $default = ''
    ): string {
        return ArrayUtility::getString(self::getParameters($request, $key), $key, $default);
    }

    /**
     * @return array<array-key, mixed>
     */
    public static function getArrayFromRequest(ServerRequestInterface $request, string $key): array
    {
        $value = self::getValue($request, $key);
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        return is_array($value) ? $value : [];
    }

    private static function getValue(ServerRequestInterface $request, string $key): mixed
    {
        return self::getParameters($request, $key)[$key] ?? null;
    }

    /**
     * Returns the parsed body if it has the key, the query parameters otherwise
     *
     * @return array<array-key, mixed>
     */
    private static function getParameters(ServerRequestInterface $request, string $key): array
    {
        $body = $request->getParsedBody();

        return is_array($body) && isset($body[$key]) ? $body : $request->getQueryParams();
    }
}
