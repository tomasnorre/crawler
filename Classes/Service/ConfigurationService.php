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
            $configuration = new CrawlerConfiguration(
                settings: $subCfg,
                parameters: GeneralUtility::explodeUrl2Array((string) $paramSets[$key]),
                origin: 'pagets',
            );
            $configurations[$key] = $this->addUrls($configuration, $pageId, $url);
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
                || !$this->appliesToPage((string) $configurationRecord['pidsonly'], $pageId)
                || $this->excludeStringExpander->isPageExcluded((string) $configurationRecord['exclude'], $pageId)
            ) {
                continue;
            }

            $configuration = CrawlerConfiguration::fromRecord(
                $configurationRecord,
                $this->parseProcessingInstructionParameters(
                    (string) $configurationRecord['processing_instruction_parameters_ts']
                )
            );
            $configurations[$key] = $this->addUrls($configuration, $pageId, '?id=' . $pageId);
        }
        return $configurations;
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
     * @return array<array-key, mixed>
     */
    private function parseProcessingInstructionParameters(string $typoScript): array
    {
        return $this->typoScriptStringFactory
            ->parseFromString($typoScript, new AstBuilder(new NoopEventDispatcher()))
            ->toArray();
    }

    /**
     * Adds the values of each parameter and the query strings of the URLs to the configuration
     */
    private function addUrls(
        CrawlerConfiguration $configuration,
        int $pageId,
        string $baseQueryString
    ): CrawlerConfiguration {
        $expandedParameters = $this->parameterExpander->expand($configuration->parameters, $pageId);

        return $configuration->withUrls(
            $expandedParameters,
            $this->queryStringCombiner->combine(
                $baseQueryString,
                $expandedParameters,
                $this->extensionSettings->maxCompileUrls
            )
        );
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        // Make sure the _cli_ user is loaded
        Bootstrap::initializeBackendAuthentication();
        return $GLOBALS['BE_USER'];
    }
}
