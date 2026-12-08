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
 * The options of a parameter part that looks up the values in a table,
 * fx. "_TABLE:tx_news_domain_model_news; _PID:58; _WHERE: hidden = 0"
 *
 * @internal
 */
final readonly class TableParameterOptions
{
    /**
     * @param int|null $storagePageUid The page to look up the records on, null for the page being crawled
     * @param string $pageUidFieldName The field holding the page of a record
     * @param string $where An additional SQL condition the records must fulfil
     * @param list<string> $additionalTables Tables added to the FROM part of the query
     * @param bool $onlyDefaultLanguageRecords Skips the translations of the records
     */
    public function __construct(
        public string $table,
        public ?int $storagePageUid = null,
        public int $recursiveDepth = 0,
        public string $fieldName = 'uid',
        public string $pageUidFieldName = 'pid',
        public string $where = '',
        public array $additionalTables = [],
        public bool $onlyDefaultLanguageRecords = false,
    ) {
    }

    /**
     * Reads the options of a parameter part like "_TABLE:pages; _PID:123; _FIELD:title".
     * Unknown options and options without a value (no colon) are ignored,
     * when an option is given twice with a value the last one wins.
     */
    public static function fromString(string $part): self
    {
        $options = self::parseOptions($part);

        return new self(
            table: $options['_TABLE'] ?? '',
            storagePageUid: isset($options['_PID']) ? (int) $options['_PID'] : null,
            recursiveDepth: (int) ($options['_RECURSIVE'] ?? 0),
            fieldName: ($options['_FIELD'] ?? '') ?: 'uid',
            pageUidFieldName: $options['_PIDFIELD'] ?? 'pid',
            where: $options['_WHERE'] ?? '',
            additionalTables: GeneralUtility::trimExplode(',', $options['_ADDTABLE'] ?? '', true),
            onlyDefaultLanguageRecords: (bool) ($options['_ENABLELANG'] ?? false),
        );
    }

    /**
     * Returns the page to look up the records on
     */
    public function getStoragePageUid(int $crawledPageUid): int
    {
        return $this->storagePageUid ?? $crawledPageUid;
    }

    /**
     * Parses "_TABLE:pages; _PID:123; _ENABLELANG" into ['_TABLE' => 'pages', '_PID' => '123']
     *
     * An option without a colon has no value, so it is skipped: its default is used, or the value
     * given before. Otherwise a repeated bare "_WHERE" would remove the filter given before.
     * Only the first colon separates the option from its value, so a value like "_WHERE:title = 'a:b'" is kept whole.
     *
     * @return array<string, string>
     */
    private static function parseOptions(string $part): array
    {
        $options = [];
        foreach (GeneralUtility::trimExplode(';', $part) as $option) {
            $keyAndValue = GeneralUtility::trimExplode(':', $option, false, 2);
            if (!isset($keyAndValue[1])) {
                continue;
            }
            $options[$keyAndValue[0]] = $keyAndValue[1];
        }
        return $options;
    }
}
