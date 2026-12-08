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
 * A parameter of a crawler configuration with the values it is expanded to, fx. "L" with the values "0" and "1"
 *
 * @internal
 *
 * @psalm-api Read by Resources/Private/Partials/Backend/ExpandedParameters.html
 */
final readonly class ExpandedParameter
{
    /**
     * @param list<string> $values
     */
    public function __construct(
        public string $name,
        public array $values,
    ) {
    }

    public function getValueCount(): int
    {
        return count($this->values);
    }
}
