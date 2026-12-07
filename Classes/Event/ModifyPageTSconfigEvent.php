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

/**
 * Lets listeners change the page TSconfig that the crawler reads its configurations from,
 * fx. to add a configuration to tx_crawler.crawlerCfg.paramSets.
 *
 * For a mounted page the page TSconfig is the one of the mount point page.
 *
 * @psalm-api PSR-14 event for integrators
 */
final class ModifyPageTSconfigEvent
{
    /**
     * @param array<array-key, mixed> $pageTSconfig
     */
    public function __construct(
        private readonly int $pageUid,
        private array $pageTSconfig,
    ) {
    }

    public function getPageUid(): int
    {
        return $this->pageUid;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function getPageTSconfig(): array
    {
        return $this->pageTSconfig;
    }

    /**
     * @param array<array-key, mixed> $pageTSconfig
     */
    public function setPageTSconfig(array $pageTSconfig): void
    {
        $this->pageTSconfig = $pageTSconfig;
    }
}
