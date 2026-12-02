<?php

declare(strict_types=1);

namespace AOE\Crawler\Service;

/*
 * (c) 2022 Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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

use AOE\Crawler\Configuration\ExtensionConfigurationProvider;
use AOE\Crawler\Configuration\ExtensionSettings;
use AOE\Crawler\Domain\Repository\ConfigurationRepository;
use AOE\Crawler\Value\CrawlerConfiguration;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Authentication\GroupResolver;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\EventDispatcher\NoopEventDispatcher;
use TYPO3\CMS\Core\TypoScript\AST\AstBuilder;
use TYPO3\CMS\Core\TypoScript\TypoScriptStringFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * @internal since v9.2.5
 */
class ConfigurationService
{
    private readonly ExtensionSettings $extensionSettings;

    public function __construct(
        private readonly QueryStringCombiner $queryStringCombiner,
        private readonly ConfigurationRepository $configurationRepository,
        private readonly GroupResolver $groupResolver,
        private readonly ParameterExpander $parameterExpander,
        private readonly ExcludeStringExpander $excludeStringExpander,
        ExtensionConfigurationProvider $extensionConfigurationProvider,
        private readonly TypoScriptStringFactory $typoScriptStringFactory,
    ) {
        $this->extensionSettings = $extensionConfigurationProvider->getExtensionSettings();
    }

    /**
     * The configurations of the page from the "tx_crawler.crawlerCfg.paramSets" of its page TSconfig, by their name
     *
     * @param array<array-key, mixed> $pageTSConfig
     * @return array<array-key, CrawlerConfiguration>
     */
    public function getConfigurationsFromPageTS(array $pageTSConfig, int $pageId, string $mountPoint = ''): array
    {
        $configurations = [];
        $paramSets = $pageTSConfig['tx_crawler.']['crawlerCfg.']['paramSets.'] ?? [];
        foreach ($paramSets as $key => $paramSet) {
            if (!is_array($paramSet)) {
                continue;
            }
            $key = str_replace('.', '', (string) $key);
            // Sub configuration for a single configuration string:
            $subCfg = $paramSet;
            $subCfg['key'] = $key;

            if (strcmp($subCfg['procInstrFilter'] ?? '', '')) {
                $subCfg['procInstrFilter'] = implode(',', GeneralUtility::trimExplode(',', $subCfg['procInstrFilter']));
            }

            if (!$this->appliesToPage((string) ($subCfg['pidsOnly'] ?? ''), $pageId)) {
                continue;
            }

            $url = '?id=' . $pageId;
            $url .= $mountPoint !== '' ? '&MP=' . $mountPoint : '';
            $configurations[$key] = $this->buildConfiguration(
                $subCfg,
                (string) $paramSets[$key],
                $pageId,
                $url,
                'pagets'
            );
        }
        return $configurations;
    }

    /**
     * Adds the configuration records of the rootline of the page to the existing configurations, by their name.
     * A record does not overwrite an existing configuration of the same name, fx. one of the page TSconfig.
     *
     * @param array<array-key, CrawlerConfiguration> $existingConfigurations
     * @return array<array-key, CrawlerConfiguration>
     */
    public function addConfigurationsFromDatabase(int $pageId, array $existingConfigurations): array
    {
        $configurations = $existingConfigurations;
        $crawlerConfigurations = $this->configurationRepository->getCrawlerConfigurationRecordsFromRootLine($pageId);
        foreach ($crawlerConfigurations as $configurationRecord) {
            $key = $configurationRecord['name'];

            if (isset($configurations[$key])
                || !$this->hasAccess($configurationRecord)
                || !$this->appliesToPage($this->getPidsOnlyOfRecord($configurationRecord), $pageId)
                || $this->isExcluded((string) $configurationRecord['exclude'], $pageId)
            ) {
                continue;
            }

            $configurations[$key] = $this->buildConfiguration(
                $this->buildSubConfigurationFromRecord($configurationRecord),
                (string) $configurationRecord['configuration'],
                $pageId,
                '?id=' . $pageId,
                'tx_crawler_configuration_' . $configurationRecord['uid']
            );
        }
        return $configurations;
    }

    /**
     * Whether the "exclude" of a configuration, fx. "5,7+2", excludes the page
     */
    private function isExcluded(string $excludeString, int $pageId): bool
    {
        return in_array($pageId, $this->excludeStringExpander->expand($excludeString), true);
    }

    /**
     * A configuration applies to all pages, unless "pidsOnly" limits it to some pages
     */
    private function appliesToPage(string $pidsOnly, int $pageId): bool
    {
        if ($pidsOnly === '') {
            return true;
        }
        return in_array((string) $pageId, GeneralUtility::trimExplode(',', $pidsOnly), true);
    }

    /**
     * A sitemap configuration only applies to the page it is stored on, as the sitemap is read once for the site
     *
     * @param array<string, mixed> $configurationRecord
     */
    private function getPidsOnlyOfRecord(array $configurationRecord): string
    {
        if ($this->isSitemapRecord($configurationRecord)) {
            return (string) $configurationRecord['pid'];
        }
        return (string) $configurationRecord['pidsonly'];
    }

    /**
     * @param array<string, mixed> $configurationRecord
     */
    private function isSitemapRecord(array $configurationRecord): bool
    {
        return (bool) ($configurationRecord['sitemap'] ?? false);
    }

    /**
     * The sitemap URL of a sitemap configuration, see CrawlerConfiguration->getSitemapUrl()
     *
     * @param array<string, mixed> $configurationRecord
     * @return array<string, string>
     */
    private function buildSitemapSettings(array $configurationRecord): array
    {
        if (!$this->isSitemapRecord($configurationRecord)) {
            return [];
        }
        return [
            'sitemapUrl' => trim((string) ($configurationRecord['sitemap_url'] ?? '')),
        ];
    }

    /**
     * @param array<string, mixed> $configurationRecord
     */
    private function hasAccess(array $configurationRecord): bool
    {
        if (empty($configurationRecord['begroups']) || $this->getBackendUser()->isAdmin()) {
            return true;
        }
        $groups = $this->groupResolver->resolveGroupsForUser($this->getBackendUser()->user ?? [], 'be_groups');
        $userGroupUids = array_column($groups, 'uid');
        $allowedGroupUids = GeneralUtility::intExplode(',', (string) $configurationRecord['begroups']);
        return array_intersect($userGroupUids, $allowedGroupUids) !== [];
    }

    /**
     * @param array<string, mixed> $configurationRecord
     * @return array<string, mixed>
     */
    private function buildSubConfigurationFromRecord(array $configurationRecord): array
    {
        $typoScriptTree = $this->typoScriptStringFactory->parseFromString(
            $configurationRecord['processing_instruction_parameters_ts'],
            new AstBuilder(new NoopEventDispatcher())
        );

        return [
            'procInstrFilter' => $configurationRecord['processing_instruction_filter'],
            'procInstrParams.' => $typoScriptTree->toArray(),
            'baseUrl' => $configurationRecord['base_url'],
            'force_ssl' => (int) $configurationRecord['force_ssl'],
            'userGroups' => $configurationRecord['fegroups'],
            'exclude' => $configurationRecord['exclude'],
            'key' => $configurationRecord['name'],
        ] + $this->buildSitemapSettings($configurationRecord);
    }

    /**
     * @param array<array-key, mixed> $settings
     */
    private function buildConfiguration(
        array $settings,
        string $parameters,
        int $pageId,
        string $baseQueryString,
        string $origin
    ): CrawlerConfiguration {
        $parsedParameters = GeneralUtility::explodeUrl2Array($parameters);
        $expandedParameters = $this->parameterExpander->expand($parsedParameters, $pageId);

        return new CrawlerConfiguration(
            settings: $settings,
            parameters: $parsedParameters,
            expandedParameters: $expandedParameters,
            queryStrings: $this->queryStringCombiner->combine(
                $baseQueryString,
                $expandedParameters,
                $this->extensionSettings->maxCompileUrls
            ),
            origin: $origin,
        );
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        // Make sure the _cli_ user is loaded
        Bootstrap::initializeBackendAuthentication();
        return $GLOBALS['BE_USER'];
    }
}
