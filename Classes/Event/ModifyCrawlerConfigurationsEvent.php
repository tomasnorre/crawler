<?php

declare(strict_types=1);

namespace AOE\Crawler\Event;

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

use AOE\Crawler\Value\CrawlerConfiguration;

/**
 * Lets listeners change the crawler configurations of a page after the crawler found them,
 * fx. to add, remove or replace a configuration, or to change the query strings of its URLs.
 *
 * The configurations are keyed by their name.
 *
 * @psalm-api PSR-14 event for integrators
 */
final class ModifyCrawlerConfigurationsEvent
{
    /**
     * @param array<array-key, CrawlerConfiguration> $configurations
     */
    public function __construct(
        private readonly int $pageUid,
        private array $configurations,
    ) {
    }

    public function getPageUid(): int
    {
        return $this->pageUid;
    }

    /**
     * @return array<array-key, CrawlerConfiguration>
     */
    public function getConfigurations(): array
    {
        return $this->configurations;
    }

    /**
     * @param array<array-key, CrawlerConfiguration> $configurations
     */
    public function setConfigurations(array $configurations): void
    {
        $this->configurations = $configurations;
    }
}
