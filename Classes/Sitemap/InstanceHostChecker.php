<?php

declare(strict_types=1);

namespace AOE\Crawler\Sitemap;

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
use GuzzleHttp\Psr7\Uri;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Decides if a host belongs to this TYPO3 instance, so a sitemap on it may be read.
 *
 * The hosts of the instance are the hosts of the bases of the sites, of their languages and of their base variants,
 * and of the base URLs of the crawler configurations, as a site with a base without host, like "/", is crawled
 * with a base URL. An IP address or localhost never belongs to the instance, even if a site uses it.
 *
 * Only the host name is checked, not the IP address it resolves to: a local development host, like a DDEV host,
 * resolves to 127.0.0.1.
 *
 * @internal
 */
final readonly class InstanceHostChecker
{
    /**
     * The last label of a host that is an IPv4 address in any notation, fx. "1", "0x7f" or "2130706433"
     */
    private const IPV4_LAST_LABEL = '/^(0x[0-9a-f]*|[0-9]+)$/i';

    public function __construct(
        private SiteFinder $siteFinder,
        private ConfigurationRepository $configurationRepository,
    ) {
    }

    public function isInstanceHost(string $host): bool
    {
        $host = $this->normalizeHost($host);
        if ($host === '' || $this->isIpAddressOrLocalhost($host)) {
            return false;
        }
        return in_array($host, $this->findInstanceHosts(), true);
    }

    /**
     * Host names are compared without case and without the dot a fully qualified host name may end with
     */
    private function normalizeHost(string $host): string
    {
        return rtrim(strtolower($host), '.');
    }

    private function isIpAddressOrLocalhost(string $host): bool
    {
        if (str_starts_with($host, '[')) {
            // An IPv6 address, fx. "[::1]"
            return true;
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return true;
        }
        $labels = explode('.', $host);
        return preg_match(self::IPV4_LAST_LABEL, end($labels)) === 1;
    }

    /**
     * @return list<string>
     */
    private function findInstanceHosts(): array
    {
        $hosts = array_map($this->getHostOfBase(...), $this->configurationRepository->findBaseUrls());
        foreach ($this->siteFinder->getAllSites() as $site) {
            $hosts = [...$hosts, ...$this->findHostsOfSite($site)];
        }
        return $hosts;
    }

    /**
     * The hosts of the site and its languages, and of all their base variants, not only the ones used in this context
     *
     * @return list<string>
     */
    private function findHostsOfSite(Site $site): array
    {
        $hosts = [$this->normalizeHost($site->getBase()->getHost())];
        foreach ($site->getAllLanguages() as $language) {
            $hosts[] = $this->normalizeHost($language->getBase()->getHost());
        }
        $configuration = $site->getConfiguration();
        $languageConfigurations = is_array($configuration['languages'] ?? null) ? $configuration['languages'] : [];
        foreach ([$configuration, ...$languageConfigurations] as $baseConfiguration) {
            $hosts = [...$hosts, ...array_map($this->getHostOfBase(...), $this->findBaseVariants($baseConfiguration))];
        }
        return $hosts;
    }

    /**
     * @return list<string>
     */
    private function findBaseVariants(mixed $baseConfiguration): array
    {
        if (!is_array($baseConfiguration) || !is_array($baseConfiguration['baseVariants'] ?? null)) {
            return [];
        }
        $bases = [];
        foreach ($baseConfiguration['baseVariants'] as $baseVariant) {
            if (is_array($baseVariant) && is_string($baseVariant['base'] ?? null)) {
                $bases[] = $baseVariant['base'];
            }
        }
        return $bases;
    }

    /**
     * The normalized host of a base, empty if it has none. Like TYPO3, a base without "//" and with a dot, like
     * "example.com/", is read as host with path, other ones, like "/" or "en/", as path.
     */
    private function getHostOfBase(string $base): string
    {
        if (!str_contains($base, '//')) {
            if (str_starts_with($base, '/') || !str_contains($base, '.')) {
                return '';
            }
            $base = '//' . $base;
        }
        try {
            return $this->normalizeHost((new Uri($base))->getHost());
        } catch (\InvalidArgumentException) {
            return '';
        }
    }
}
