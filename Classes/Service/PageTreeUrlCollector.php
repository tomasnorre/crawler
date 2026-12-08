<?php

declare(strict_types=1);

namespace AOE\Crawler\Service;

/*
 * (c) 2021 Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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

use AOE\Crawler\Queue\CrawlRun;
use AOE\Crawler\Queue\QueueEntryWriter;
use AOE\Crawler\Value\CrawlerConfiguration;
use AOE\Crawler\Value\QueueRow;
use TYPO3\CMS\Backend\Tree\View\PageTreeView;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\DebugUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Walks the page tree and collects the URLs of the crawler configurations of each page,
 * as rows for display in the backend module and the CLI. Depending on the options of the CrawlRun,
 * the URLs are added to the queue or collected for download.
 *
 * @internal
 */
final class PageTreeUrlCollector
{
    public function __construct(
        private readonly PageRepository $pageRepository,
        private readonly IconFactory $iconFactory,
        private readonly ExcludeStringExpander $excludeStringExpander,
        private readonly PageConfigurationResolver $pageConfigurationResolver,
        private readonly QueueEntryWriter $queueEntryWriter,
    ) {
    }

    /**
     * Returns the rows of the page tree with their URLs, fx. for the backend module.
     * The URLs are handled according to the options of the run, which also collects them.
     *
     * @param int $pageUid Root page uid to start from
     * @param int $depth Depth of tree, 0 = only the root page, 1 = one sublevel, 99 = infinite
     * @return list<QueueRow>
     */
    public function collect(int $pageUid, int $depth, CrawlRun $run): array
    {
        $permissionClause = $this->getBackendUser()->getPagePermsClause(Permission::PAGE_SHOW);
        $pageTree = $this->buildPageTree($pageUid, $depth, $permissionClause);

        $queueRows = [];
        foreach ($pageTree->tree as $treeItem) {
            $pageRow = $treeItem['row'];
            $pageTitleHTML = (string) $treeItem['HTML'];

            if ($pageRow['doktype'] === PageRepository::DOKTYPE_MOUNTPOINT) {
                $queueRows = array_merge(
                    $queueRows,
                    $this->getQueueRowsForMountPoint($run, $pageRow, $pageTitleHTML, $depth, $permissionClause)
                );
                continue;
            }

            $queueRows = array_merge($queueRows, $this->getQueueRowsForTreePage($run, $pageRow, $pageTitleHTML));
        }

        return $queueRows;
    }

    private function buildPageTree(int $pageUid, int $depth, string $permissionClause): PageTreeView
    {
        $pageTree = $this->createPageTreeView($permissionClause);

        $rootPageRow = BackendUtility::readPageAccess($pageUid, $permissionClause);
        if (is_array($rootPageRow)) {
            $pageTree->tree[] = [
                'row' => $rootPageRow,
                'HTML' => $this->iconFactory->getIconForRecord('pages', $rootPageRow, IconSize::SMALL),
            ];
        }

        if ($depth) {
            $pageTree->getTree($pageUid, $depth, '');
        }

        return $pageTree;
    }

    /**
     * Returns the rows of the mounted pages, followed by the row of the mount point page itself.
     * With "mount_pid_ol" set, the mounted page is shown in place of the mount point page.
     *
     * @param array<string, mixed> $mountPointRow
     * @return list<QueueRow>
     */
    private function getQueueRowsForMountPoint(
        CrawlRun $run,
        array $mountPointRow,
        string $pageTitleHTML,
        int $depth,
        string $permissionClause
    ): array {
        $mountPointPage = $this->pageRepository->getPage($mountPointRow['uid']);
        $mountPoint = $mountPointPage['mount_pid'] . '-' . $mountPointRow['uid'];

        $queueRows = $this->getQueueRowsForMountedPages(
            $run,
            (int) $mountPointPage['mount_pid'],
            $depth,
            $permissionClause,
            $pageTitleHTML,
            $mountPoint
        );

        if (!$mountPointPage['mount_pid_ol']) {
            // Without overlay, the mount point page is crawled as itself, outside of the mount point
            return array_merge($queueRows, $this->getQueueRowsForTreePage($run, $mountPointRow, $pageTitleHTML));
        }

        // With overlay, the mounted page is crawled in place of the mount point page
        $mountedPageRow = $mountPointRow;
        $mountedPageRow['uid'] = $mountPointPage['mount_pid'];
        return array_merge(
            $queueRows,
            $this->getQueueRowsForTreePage($run, $mountedPageRow, $pageTitleHTML, $mountPoint)
        );
    }

    /**
     * @return list<QueueRow>
     */
    private function getQueueRowsForMountedPages(
        CrawlRun $run,
        int $mountedPageUid,
        int $depth,
        string $permissionClause,
        string $pageTitleHTML,
        string $mountPoint
    ): array {
        $mountedPageTree = $this->createPageTreeView($permissionClause);
        $mountedPageTree->getTree($mountedPageUid, $depth);

        $queueRows = [];
        foreach ($mountedPageTree->tree as $treeItem) {
            $queueRows = array_merge(
                $queueRows,
                $this->getQueueRowsForTreePage($run, $treeItem['row'], $pageTitleHTML, $mountPoint)
            );
        }
        return $queueRows;
    }

    /**
     * @param array<string, mixed> $pageRow
     * @return list<QueueRow>
     */
    private function getQueueRowsForTreePage(
        CrawlRun $run,
        array $pageRow,
        string $pageTitleHTML,
        string $mountPoint = ''
    ): array {
        $pageTitle = BackendUtility::getRecordTitle('pages', $pageRow, true);
        return $this->getQueueRowsForPage($run, $pageRow, $pageTitle, $pageTitleHTML, $mountPoint);
    }

    private function createPageTreeView(string $permissionClause): PageTreeView
    {
        $pageTree = GeneralUtility::makeInstance(PageTreeView::class);
        $pageTree->init(empty($permissionClause) ? '' : ('AND ' . $permissionClause));
        return $pageTree;
    }

    /**
     * Returns the rows of a page, one per configuration showing its URLs and parameters
     *
     * @param string $mountPoint The mount point the page is shown in, fx. "3-7", or empty
     * @return list<QueueRow>
     * @param array<string, mixed> $pageRow
     */
    public function getQueueRowsForPage(
        CrawlRun $run,
        array $pageRow,
        string $pageTitle,
        string $pageTitleHTML = '',
        string $mountPoint = ''
    ): array {
        $skipReason = $this->pageConfigurationResolver->getSkipReason($pageRow);
        if ($skipReason !== null) {
            return [$this->createRowWithoutConfiguration($pageTitle, $pageTitleHTML, ' (' . $skipReason . ')')];
        }

        $configurations = $run->getSelectedConfigurations(
            $this->pageConfigurationResolver->getConfigurationsForPage((int) $pageRow['uid'], $mountPoint)
        );
        if ($configurations === []) {
            return [$this->createRowWithoutConfiguration($pageTitle, $pageTitleHTML, '')];
        }

        $queueRowCollection = [];
        foreach ($configurations as $configurationKey => $configuration) {
            // Only the first row of a page shows the page title
            $queueRowCollection[] = $this->createRowForConfiguration(
                $queueRowCollection === [] ? $pageTitle : '',
                $pageTitleHTML,
                (string) $configurationKey,
                $pageRow,
                $configuration,
                $run
            );
        }

        return $queueRowCollection;
    }

    private function createRowWithoutConfiguration(string $pageTitle, string $pageTitleHTML, string $message): QueueRow
    {
        return new QueueRow(pageTitle: $pageTitle, pageTitleHTML: $pageTitleHTML, message: $message);
    }

    /**
     * @param array<string, mixed> $pageRow
     */
    private function createRowForConfiguration(
        string $pageTitle,
        string $pageTitleHTML,
        string $configurationKey,
        array $pageRow,
        CrawlerConfiguration $configuration,
        CrawlRun $run
    ): QueueRow {
        $excludedPages = $this->excludeStringExpander->expand($configuration->getExclude());
        if (in_array($pageRow['uid'], $excludedPages, true)) {
            return new QueueRow(
                pageTitle: $pageTitle,
                pageTitleHTML: $pageTitleHTML,
                message: '(Page is excluded in this configuration)',
                configurationKey: $configurationKey,
            );
        }

        return new QueueRow(
            pageTitle: $pageTitle,
            pageTitleHTML: $pageTitleHTML,
            configurationKey: $configurationKey,
            parameterConfig: $this->renderParameterConfig($configuration->parameters),
            valuesExpanded: $this->renderExpandedParameters($configuration->expandedParameters),
            urls: $this->queueEntryWriter->addUrlsOfConfiguration($configuration, $pageRow, $run),
            options: $this->getQueueRowOptions($configuration),
            parameters: DebugUtility::viewArray($configuration->getProcessingInstructionParameters() ?? []),
        );
    }

    /**
     * A table with the values of each parameter, followed by the number of combinations, fx. "Comb: 2*3=6"
     *
     * @param array<array-key, array<array-key, mixed>> $paramExpanded
     */
    private function renderExpandedParameters(array $paramExpanded): string
    {
        $tableRows = '';
        $valueCounts = [];
        foreach ($paramExpanded as $parameter => $values) {
            $tableRows .= '
                            <tr>
                                <td>' . htmlspecialchars('&' . $parameter . '=') . '<br/>(' . count($values) . ')</td>
                                <td nowrap="nowrap">' . nl2br(htmlspecialchars(implode(chr(10), $values))) . '</td>
                            </tr>
                        ';
            $valueCounts[] = count($values);
        }

        $table = $tableRows !== '' ? '<table>' . $tableRows . '</table>' : '';
        return $table . 'Comb: ' . implode('*', $valueCounts) . '=' . array_product($valueCounts);
    }

    /**
     * The user groups and processing instructions of the configuration, "0" counts as none
     *
     * @return list<string>
     */
    private function getQueueRowOptions(CrawlerConfiguration $configuration): array
    {
        $options = [];
        $userGroups = $configuration->getUserGroups();
        if (!in_array($userGroups, ['', '0'], true)) {
            $options[] = 'User Groups: ' . $userGroups;
        }
        $processingInstructionFilter = $configuration->getProcessingInstructionFilter();
        if (!in_array($processingInstructionFilter, ['', '0'], true)) {
            $options[] = 'ProcInstr: ' . $processingInstructionFilter;
        }
        return $options;
    }

    /**
     * The parsed parameters, one per line, fx. "&L=[0|1]"
     *
     * @param array<array-key, mixed> $paramParsed
     */
    private function renderParameterConfig(array $paramParsed): string
    {
        $parameters = GeneralUtility::implodeArrayForUrl('', $paramParsed);
        return nl2br(htmlspecialchars(rawurldecode(trim(str_replace('&', chr(10) . '&', $parameters)))));
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        // Make sure the _cli_ user is loaded
        Bootstrap::initializeBackendAuthentication();
        return $GLOBALS['BE_USER'];
    }
}
