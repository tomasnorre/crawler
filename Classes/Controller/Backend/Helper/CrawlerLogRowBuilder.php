<?php

declare(strict_types=1);

namespace AOE\Crawler\Controller\Backend\Helper;

/*
 * (c) 2023-     Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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

use AOE\Crawler\Controller\Backend\BackendModuleCrawlerLogController;
use AOE\Crawler\Value\CrawlResult;
use AOE\Crawler\Value\QueueEntry;
use AOE\Crawler\Value\QueueParameters;
use AOE\Crawler\Value\TypedArray;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Imaging\Icon;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Builds the table rows of the Crawler log, and the rows of its CSV export, from the queue entries of a page.
 *
 * @internal
 */
class CrawlerLogRowBuilder
{
    /**
     * The result status of a queue entry that is not crawled yet
     */
    public const STATUS_NOT_CRAWLED = '-';

    public function __construct(
        private readonly IconFactory $iconFactory,
        private readonly BackendModuleUrlBuilder $backendModuleUrlBuilder
    ) {
    }

    /**
     * Builds one table row per queue entry of the page. Without entries, the page gets one row that says so.
     * Returns the table rows, and the CSV rows if requested.
     *
     * @throws RouteNotFoundException
     *
     * @param list<QueueEntry> $logEntriesForPage
     * @return array{0: non-empty-list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    public function buildRowsForPage(
        array $logEntriesForPage,
        int $setId,
        string $pageTitleHtml,
        bool $showResultLog,
        bool $showFeVars,
        bool $withCsvRows = false,
    ): array {
        $row = $this->getRowDefaults($showResultLog, $showFeVars);

        if ($logEntriesForPage === []) {
            $row['title'] = $pageTitleHtml;
            $row['noEntries'] = $this->getLanguageService()->sL('crawler.messages:labels.noentries');
            return [[$row], []];
        }

        $refreshIcon = $this->iconFactory->getIcon('actions-system-refresh', IconSize::SMALL);
        $rows = [];
        $csvRows = [];
        foreach ($logEntriesForPage as $index => $logEntry) {
            // Only the first row carries the page title, spanning all rows of the page
            $row['title'] = $index === 0 ? $pageTitleHtml : '';
            $row['titleRowSpan'] = $index === 0 ? count($logEntriesForPage) : 1;

            $row = $this->buildRow($logEntry, $row, $setId, $showResultLog, $showFeVars, $refreshIcon);
            $rows[] = $row;
            if ($withCsvRows) {
                $csvRows[] = $this->buildCsvRow($logEntry, $row['columns']);
            }
        }

        return [$rows, $csvRows];
    }

    /**
     * The row spans of a row, the result log replaces two columns and the frontend variables add three
     *
     * @return array{titleRowSpan: int, colSpan: int}
     */
    public function getRowDefaults(bool $showResultLog, bool $showFeVars): array
    {
        return [
            'titleRowSpan' => 1,
            'colSpan' => 9
                        + ($showResultLog ? -1 : 0)
                        + ($showFeVars ? 3 : 0),
        ];
    }

    /**
     * @throws RouteNotFoundException
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function buildRow(
        QueueEntry $logEntry,
        array $row,
        int $setId,
        bool $showResultLog,
        bool $showFeVars,
        Icon $refreshIcon,
    ): array {
        $result = CrawlResult::fromResultData($logEntry->resultData);
        $resultStatus = $result?->getStatus() ?? self::STATUS_NOT_CRAWLED;
        $isError = str_contains($resultStatus, 'Error');

        $rowData = $this->buildRowData($logEntry, $showResultLog, $resultStatus, $result);
        $rowData = $this->addFrontendVariables($showFeVars, $result, $rowData);

        $row['trClass'] = $isError ? 'bg-danger' : '';
        $row['qid'] = [
            'link' => $this->getModuleUrl('qid_details', $logEntry->qid, $setId),
            'link-text' => (string) $logEntry->qid,
        ];
        $row['refresh'] = [
            'link' => $this->getModuleUrl('qid_read', $logEntry->qid, $setId),
            'link-text' => $refreshIcon,
            'warning' => $isError ? $this->iconFactory->getIcon('actions-ban', IconSize::SMALL) : '',
        ];

        return $this->addColumns($rowData, $row);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRowData(
        QueueEntry $logEntry,
        bool $showResultLog,
        string $resultStatus,
        ?CrawlResult $result
    ): array {
        $parameters = $logEntry->getQueueParameters();

        $rowData = [];
        if ($showResultLog) {
            $rowData['result_log'] = $this->getResultLog($result);
        } else {
            $rowData['scheduled'] = $this->formatDateTime($logEntry->scheduled);
            $rowData['exec_time'] = $this->formatDateTime($logEntry->execTime);
        }
        $rowData['result_status'] = GeneralUtility::fixed_lgd_cs($resultStatus, 50);
        $rowData['url'] = htmlspecialchars($this->getUrl($parameters), ENT_QUOTES | ENT_HTML5);
        $rowData['feUserGroupList'] = $parameters?->getFeUserGroupList() ?? '';
        $rowData['procInstructions'] = implode('; ', $parameters?->getProcessingInstructions() ?? []);
        $rowData['set_id'] = (string) $logEntry->setId;

        return $rowData;
    }

    /**
     * The URL of the entry, or the alternative URL ("alturl") an integrator added to its parameters
     */
    private function getUrl(?QueueParameters $parameters): string
    {
        $url = $parameters?->getUrl() ?? '';
        if ($url !== '') {
            return $url;
        }
        return $parameters instanceof QueueParameters ? (new TypedArray($parameters->toArray()))->getString(
            'alturl'
        ) : '';
    }

    private function formatDateTime(int $timestamp): string
    {
        return $timestamp > 0 ? BackendUtility::datetime($timestamp) : '-';
    }

    /**
     * @throws RouteNotFoundException
     */
    private function getModuleUrl(string $parameterName, int $queueId, int $setId): UriInterface
    {
        return $this->backendModuleUrlBuilder->buildModuleUrl(
            [
                $parameterName => $queueId,
                'setID' => $setId,
            ],
            BackendModuleCrawlerLogController::BACKEND_MODULE
        );
    }

    private function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }

    /**
     * The CSV export always has the scheduled time, the execution time, the result log and the queue id
     *
     * @param array<string, mixed> $columns
     * @return array<string, mixed>
     */
    private function buildCsvRow(QueueEntry $logEntry, array $columns): array
    {
        $resultLog = $this->getResultLog(CrawlResult::fromResultData($logEntry->resultData));
        $csvRow = [];
        $csvRow['scheduled'] = BackendUtility::datetime($logEntry->scheduled);
        $csvRow['exec_time'] = $this->formatDateTime($logEntry->execTime);
        $csvRow['result_status'] = $columns['result_status'];
        $csvRow['url'] = $columns['url'];
        $csvRow['feUserGroupList'] = $columns['feUserGroupList'];
        $csvRow['procInstructions'] = $columns['procInstructions'];
        $csvRow['set_id'] = $columns['set_id'];
        $csvRow['result_log'] = str_replace(chr(10), '// ', $resultLog);
        $csvRow['qid'] = $logEntry->qid;
        return $csvRow;
    }

    private function getResultLog(?CrawlResult $result): string
    {
        return implode(chr(10), $result?->getLog() ?? []);
    }

    /**
     * @param array<string, mixed> $rowData
     * @return array<string, mixed>
     */
    private function addFrontendVariables(bool $showFeVars, ?CrawlResult $result, array $rowData): array
    {
        if ($showFeVars) {
            $frontendVariables = $result?->getVars() ?? [];
            $rowData['tsfe_id'] = $frontendVariables['id'] ?? '';
            $rowData['tsfe_gr_list'] = $frontendVariables['gr_list'] ?? '';
        }
        return $rowData;
    }

    /**
     * Adds the row data as columns to the row, HTML escaped except the URL, which is escaped already
     *
     * @param array<string, mixed> $rowData
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function addColumns(array $rowData, array $row): array
    {
        foreach ($rowData as $field => $value) {
            $row['columns'][$field] = $field === 'url'
                ? $value
                : $this->escapeValue($value);
        }

        return $row;
    }

    private function escapeValue(mixed $value): string
    {
        return nl2br(htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5));
    }
}
