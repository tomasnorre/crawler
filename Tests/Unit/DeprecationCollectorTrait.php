<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit;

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
 * Collects the deprecations a callable triggers.
 *
 * failOnDeprecation of PHPUnit only sees deprecations of the files in Classes/. Infection runs the mutated code
 * from another directory, so tests that a code path triggers no deprecation have to collect them themselves.
 * Use it in tests with the attribute #[WithoutErrorHandler].
 */
trait DeprecationCollectorTrait
{
    /**
     * @return list<string> The messages of the deprecations
     */
    private function collectDeprecations(callable $callable): array
    {
        $deprecations = [];
        set_error_handler(
            static function (int $level, string $message) use (&$deprecations): bool {
                $deprecations[] = $message;
                return true;
            },
            E_USER_DEPRECATED
        );
        try {
            $callable();
        } finally {
            restore_error_handler();
        }
        return $deprecations;
    }
}
