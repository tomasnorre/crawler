<?php

declare(strict_types=1);

namespace AOE\Crawler\Command;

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
use Symfony\Component\Console\Input\InputInterface;

/**
 * Reads arguments and options of a console command with a fixed type.
 *
 * Values that cannot be converted (null, an array for multi-value inputs, or a non-numeric value for integers)
 * are replaced by the given default.
 *
 * @internal
 */
final readonly class TypedInput
{
    public function __construct(
        private InputInterface $input
    ) {
    }

    public function getStringArgument(string $name, string $default = ''): string
    {
        return $this->getArgument($name)->getString($name, $default);
    }

    public function getIntArgument(string $name, int $default = 0): int
    {
        return $this->getArgument($name)->getInt($name, $default);
    }

    public function getStringOption(string $name, string $default = ''): string
    {
        return $this->getOption($name)->getString($name, $default);
    }

    public function getIntOption(string $name, int $default = 0): int
    {
        return $this->getOption($name)->getInt($name, $default);
    }

    /**
     * Reads a single argument, so undefined arguments still throw
     */
    private function getArgument(string $name): TypedArray
    {
        return new TypedArray([
            $name => $this->input->getArgument($name),
        ]);
    }

    /**
     * Reads a single option, so undefined options still throw
     */
    private function getOption(string $name): TypedArray
    {
        return new TypedArray([
            $name => $this->input->getOption($name),
        ]);
    }
}
