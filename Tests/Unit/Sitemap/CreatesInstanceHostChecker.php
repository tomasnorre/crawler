<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Sitemap;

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

use AOE\Crawler\Domain\Repository\ConfigurationRepository;
use AOE\Crawler\Sitemap\InstanceHostChecker;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Creates an InstanceHostChecker for tests of classes that read sitemaps
 */
trait CreatesInstanceHostChecker
{
    /**
     * @param list<string> $baseUrls The base URLs of the crawler configurations
     * @param list<Site> $sites
     */
    private function createInstanceHostChecker(
        array $baseUrls = ['https://example.com'],
        array $sites = []
    ): InstanceHostChecker {
        $siteFinder = $this->createStub(SiteFinder::class);
        $siteFinder->method('getAllSites')->willReturn($sites);
        $configurationRepository = $this->createStub(ConfigurationRepository::class);
        $configurationRepository->method('findBaseUrls')->willReturn($baseUrls);
        return new InstanceHostChecker($siteFinder, $configurationRepository);
    }
}
