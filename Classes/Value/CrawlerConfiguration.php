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

use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A crawler configuration of a page, from the "tx_crawler.crawlerCfg.paramSets" of its page TSconfig
 * or from a crawler configuration record
 *
 * Listeners of the ModifyCrawlerConfigurationsEvent get and set it.
 *
 * @psalm-api Part of the ModifyCrawlerConfigurationsEvent
 */
final readonly class CrawlerConfiguration
{
    /**
     * @param array<array-key, mixed> $settings The settings, fx. "key", "procInstrFilter" and "baseUrl":
     *                                          the paramSet of the page TSconfig or the fields of the record
     * @param array<array-key, mixed> $parameters The parameters as written in the configuration, fx. ['L' => '[0|1]']
     * @param array<array-key, array<array-key, mixed>> $expandedParameters The values of each parameter, fx. ['L' => [0, 1]]
     * @param list<string> $queryStrings The query strings of the URLs, one for each combination of the parameter values
     * @param string $origin Where the configuration comes from: "pagets" or "tx_crawler_configuration_<uid>"
     */
    public function __construct(
        public array $settings,
        public array $parameters = [],
        public array $expandedParameters = [],
        public array $queryStrings = [],
        public string $origin = '',
    ) {
    }

    /**
     * Creates the configuration from a crawler configuration record (tx_crawler_configuration),
     * without the expanded parameters and query strings, see withUrls()
     *
     * @param array<array-key, mixed> $record
     * @param array<array-key, mixed> $processingInstructionParameters The parsed TypoScript of the field
     *                                                                 "processing_instruction_parameters_ts"
     */
    public static function fromRecord(array $record, array $processingInstructionParameters): self
    {
        $fields = new TypedArray($record);

        return new self(
            // The settings have the same keys, order and types as before, so the hashes in the queue stay valid
            settings: [
                'procInstrFilter' => $fields->getString('processing_instruction_filter'),
                'procInstrParams.' => $processingInstructionParameters,
                'baseUrl' => $fields->getString('base_url'),
                'force_ssl' => $fields->getInt('force_ssl'),
                'userGroups' => $fields->getString('fegroups'),
                'exclude' => $fields->getString('exclude'),
                'key' => $fields->getString('name'),
            ],
            parameters: GeneralUtility::explodeUrl2Array($fields->getString('configuration')),
            origin: 'tx_crawler_configuration_' . $fields->getInt('uid'),
        );
    }

    /**
     * A copy of the configuration with the values of each parameter and the query strings of the URLs
     *
     * @param array<array-key, array<array-key, mixed>> $expandedParameters
     * @param list<string> $queryStrings
     */
    public function withUrls(array $expandedParameters, array $queryStrings): self
    {
        return new self(
            settings: $this->settings,
            parameters: $this->parameters,
            expandedParameters: $expandedParameters,
            queryStrings: $queryStrings,
            origin: $this->origin,
        );
    }

    /**
     * Creates the configuration from the array the deprecated processUrls hook works with
     *
     * @param array<array-key, mixed> $configuration
     */
    public static function fromArray(array $configuration): self
    {
        $fields = new TypedArray($configuration);

        return new self(
            settings: $fields->getArray('subCfg'),
            parameters: $fields->getArray('paramParsed'),
            expandedParameters: array_filter($fields->getArray('paramExpanded'), is_array(...)),
            queryStrings: $fields->getStringList('URLs'),
            origin: $fields->getString('origin'),
        );
    }

    /**
     * The array the deprecated processUrls hook works with
     *
     * @return array{subCfg: array<array-key, mixed>, paramParsed: array<array-key, mixed>, paramExpanded: array<array-key, array<array-key, mixed>>, origin: string, URLs: list<string>}
     */
    public function toArray(): array
    {
        return [
            'subCfg' => $this->settings,
            'paramParsed' => $this->parameters,
            'paramExpanded' => $this->expandedParameters,
            'origin' => $this->origin,
            'URLs' => $this->queryStrings,
        ];
    }

    public function getName(): string
    {
        return $this->getSettings()->getString('key');
    }

    /**
     * Comma separated processing instructions, fx. "tx_indexedsearch_reindex", empty for none
     */
    public function getProcessingInstructionFilter(): string
    {
        return $this->getSettings()->getString('procInstrFilter');
    }

    /**
     * @return array<array-key, mixed>|null The parameters of the processing instructions, null if there are none
     */
    public function getProcessingInstructionParameters(): ?array
    {
        $parameters = $this->settings['procInstrParams.'] ?? null;
        return is_array($parameters) ? $parameters : null;
    }

    /**
     * The base URL the URLs are built with instead of the one of the site, null if there is none
     */
    public function getBaseUrl(): ?string
    {
        $baseUrl = $this->getSettings()->getString('baseUrl');
        return $baseUrl !== '' ? $baseUrl : null;
    }

    /**
     * Whether the URLs are built with https (1), http (-1) or the scheme of the site (0)
     */
    public function getForceSsl(): int
    {
        return $this->getSettings()->getInt('force_ssl');
    }

    /**
     * Comma separated uids of the frontend user groups the pages are crawled with, fx. "1,2"
     */
    public function getUserGroups(): string
    {
        return $this->getSettings()->getString('userGroups');
    }

    /**
     * The pages the configuration excludes, fx. "5,7+2"
     */
    public function getExclude(): string
    {
        return $this->getSettings()->getString('exclude');
    }

    /**
     * Identifies the configuration in the queue, see QueueRepository->hasPendingQueueEntriesForPage().
     * It is made of the same values in the same order as before, so the hashes in the queue stay valid.
     */
    public function getHash(): string
    {
        return md5(serialize([
            'subCfg' => $this->settings,
            'paramParsed' => $this->parameters,
            'origin' => $this->origin,
        ]));
    }

    private function getSettings(): TypedArray
    {
        return new TypedArray($this->settings);
    }
}
