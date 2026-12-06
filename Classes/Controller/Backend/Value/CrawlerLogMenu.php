<?php

declare(strict_types=1);

namespace AOE\Crawler\Controller\Backend\Value;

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
 * LICEAOE\Crawler\Controller\Backend\ValueE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

/**
 * A drop-down or checkbox of the Crawler log that filters the shown log entries.
 *
 * @internal
 *
 * @psalm-api Read by Resources/Private/Templates/Backend/ShowLog.html
 */
final readonly class CrawlerLogMenu
{
    /**
     * @param string $name The request parameter the menu sets
     * @param string $scriptUrl The URL the module navigates to when the value changes, with ${value} for the new value
     * @param array<array-key, string> $menuItems The labels of the drop-down by value, empty for a checkbox
     */
    public function __construct(
        public string $name,
        public int|string|bool $currentValue,
        public string $scriptUrl,
        public array $menuItems = [],
    ) {
    }
}
