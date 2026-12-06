<?php

declare(strict_types=1);

namespace AOE\Crawler\Controller\Backend;

/*
 * (c) 2022-     Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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

use AOE\Crawler\Controller\Backend\Helper\CrawlerLogCsvDownload;
use AOE\Crawler\Controller\Backend\Helper\UrlBuilder;
use AOE\Crawler\Controller\Backend\Interface\BackendModuleControllerInterface;
use AOE\Crawler\Controller\Backend\Value\CrawlerLogRequest;
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Queue\CrawlPriority;
use AOE\Crawler\Queue\CrawlUrlMessageDispatcher;
use AOE\Crawler\Queue\Message\CrawlUrlMessage;
use AOE\Crawler\Service\BackendModuleLogService;
use AOE\Crawler\Service\BackendModuleScriptUrlService;
use AOE\Crawler\Value\CrawlResult;
use AOE\Crawler\Value\QueueEntry;
use AOE\Crawler\Value\QueueFilter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Tree\View\PageTreeView;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\DebugUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * @internal since v12.0.0
 *
 * @psalm-api Backend module, registered in Configuration/Backend/Modules.php
 */
#[AsController]
final class BackendModuleCrawlerLogController extends AbstractBackendModuleController implements BackendModuleControllerInterface
{
    public const BACKEND_MODULE = 'web_site_crawler_log';

    /**
     * @var array<string, array<array-key, string>>
     */
    private readonly array $backendModuleMenu;

    public function __construct(
        private readonly QueueRepository $queueRepository,
        private readonly CrawlerLogCsvDownload $crawlerLogCsvDownload,
        private readonly IconFactory $iconFactory,
        private readonly CrawlUrlMessageDispatcher $crawlUrlMessageDispatcher,
        private readonly BackendModuleLogService $backendModuleLogService,
        private readonly BackendModuleScriptUrlService $backendModuleScriptUrlService,
        private readonly UrlBuilder $urlBuilder,
        ModuleTemplateFactory $moduleTemplateFactory,
    ) {
        parent::__construct($moduleTemplateFactory);
        $this->backendModuleMenu = $this->getModuleMenu();
    }

    #[\Override]
    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $logRequest = CrawlerLogRequest::fromRequest($request);
        $this->pageUid = $logRequest->pageUid;
        $this->moduleTemplate = $this->setupView($request, $this->pageUid);
        $this->moduleTemplate = $this->moduleTemplate->makeDocHeaderModuleMenu([
            'id' => $this->pageUid,
        ]);

        if (!$this->pageUid) {
            $this->moduleTemplate->assign('noPageSelected', true);
            return $this->moduleTemplate->renderResponse('Backend/ShowLog');
        }
        return $this->assignValues($request, $logRequest)
            ?? $this->moduleTemplate->renderResponse('Backend/ShowLog');
    }

    /**
     * @return array{array<string, mixed>, string} The queue entry with decoded parameters and result data, and its result status
     */
    private function getQueueEntry(int $queueId, bool $showResultLog): array
    {
        $queueEntry = $this->queueRepository->getQueueEntriesByQid($queueId, true);
        if (!$queueEntry instanceof QueueEntry) {
            return [[], BackendModuleLogService::STATUS_NOT_CRAWLED];
        }
        return $this->decodeQueueEntry($queueEntry, $showResultLog);
    }

    /**
     * @return array{array<string, mixed>, string} The queue entry with decoded parameters and result data, and its result status
     */
    private function decodeQueueEntry(QueueEntry $queueEntry, bool $showResultLog): array
    {
        $row = $queueEntry->toRow();
        $row['parameters'] = $queueEntry->getQueueParameters()?->toArray();
        $result = CrawlResult::fromResultData($queueEntry->resultData);
        $row['result_data'] = $result instanceof CrawlResult ? [
            'content' => $this->getDisplayedContent($result, $showResultLog),
        ] : null;
        return [$row, $result?->getStatus() ?? BackendModuleLogService::STATUS_NOT_CRAWLED];
    }

    /**
     * The content of the crawl result, without the log unless the result log is shown
     */
    private function getDisplayedContent(CrawlResult $result, bool $showResultLog): mixed
    {
        $content = $result->getContent();
        if (!$showResultLog && is_array($content)) {
            unset($content['log']);
        }
        return $content;
    }

    /**
     * Re-crawls an already crawled entry, requested by an editor and therefore with high priority
     */
    private function dispatchRecrawlRequest(?int $queueId): void
    {
        if ($queueId === null) {
            return;
        }
        $this->crawlUrlMessageDispatcher->dispatch(new CrawlUrlMessage($queueId, true), priority: CrawlPriority::High);
    }

    /**
     * Returns the log entries per page and the CSV rows of the selected page tree
     *
     * @return array{0: list<non-empty-list<array<string, mixed>>>, 1: list<array<string, mixed>>}
     */
    private function getLogEntriesOfPageTree(CrawlerLogRequest $logRequest): array
    {
        $tree = $this->buildPageTree($logRequest->logDepth);
        $queueFilter = new QueueFilter($logRequest->logDisplay);

        if ($logRequest->isFlushRequested) {
            $this->queueRepository->flushQueue($queueFilter);
        }

        $logEntriesPerPage = [];
        $csvData = [];
        // Traverse page tree, limited to 1000 pages:
        foreach (array_slice($tree->tree, 0, 1000) as $data) {
            $logEntriesOfPage = $this->queueRepository->getQueueEntriesForPageId(
                (int) $data['row']['uid'],
                $logRequest->itemsPerPage,
                $queueFilter
            );

            [$logEntriesPerPage[], $csvRows] = $this->backendModuleLogService->addRows(
                $logEntriesOfPage,
                $logRequest->setId,
                $data['HTML'] . BackendUtility::getRecordTitle('pages', $data['row'], true),
                $logRequest->showResultLog,
                $logRequest->showFeVars,
                $logRequest->isCsvExportRequested
            );
            array_push($csvData, ...$csvRows);
        }

        return [$logEntriesPerPage, $csvData];
    }

    private function buildPageTree(int $logDepth): PageTreeView
    {
        $tree = GeneralUtility::makeInstance(PageTreeView::class);
        $perms_clause = $GLOBALS['BE_USER']->getPagePermsClause(1);
        $tree->init('AND ' . $perms_clause);

        // Set root row:
        $pageinfo = BackendUtility::readPageAccess($this->pageUid, $perms_clause);

        if (is_array($pageinfo)) {
            $HTML = $this->iconFactory->getIconForRecord('pages', $pageinfo, IconSize::SMALL)->render();
            $tree->tree[] = [
                'row' => $pageinfo,
                'HTML' => $HTML,
            ];
        }

        // Get branch beneath:
        if ($logDepth > 0) {
            $tree->getTree($this->pageUid, $logDepth);
        }

        return $tree;
    }

    /**
     * Returns the CSV download if it was requested, otherwise assigns the values of the log to the view
     *
     * @throws RouteNotFoundException
     */
    private function assignValues(ServerRequestInterface $request, CrawlerLogRequest $logRequest): ?ResponseInterface
    {
        $logEntriesPerPage = [];
        $csvData = [];

        $this->dispatchRecrawlRequest($logRequest->queueIdToRecrawl);

        if ($logRequest->queueIdToShow !== null) {
            [$queueEntry, $resultStatus] = $this->getQueueEntry(
                $logRequest->queueIdToShow,
                $logRequest->showResultLog
            );
            $this->moduleTemplate->assignMultiple([
                'queueStatus' => $resultStatus,
                'queueDetails' => DebugUtility::viewArray($queueEntry),
            ]);
        } else {
            [$logEntriesPerPage, $csvData] = $this->getLogEntriesOfPageTree($logRequest);
            $this->moduleTemplate->assign('logEntriesPerPage', $logEntriesPerPage);
        }

        if ($logRequest->isCsvExportRequested) {
            $csvDownload = $this->createCsvDownload($csvData);
            if ($csvDownload instanceof ResponseInterface) {
                return $csvDownload;
            }
        }

        $queryParams = [
            'setID' => $logRequest->setId,
            'displayLog' => $logRequest->logDisplay,
            'itemsPerPage' => $logRequest->itemsPerPage,
            'ShowFeVars' => (int) $logRequest->showFeVars,
            'ShowResultLog' => (int) $logRequest->showResultLog,
            'logDepth' => $logRequest->logDepth,
        ];
        $queueDetailsQueryString = $this->getQueueDetailsQueryString($logRequest->queueIdToShow);

        $this->moduleTemplate->assignMultiple([
            'backendModuleUrl' => $this->getBackendModuleUrl(),
            'actionUrl' => '',
            'queueId' => $logRequest->queueIdToShow,
            'setId' => $logRequest->setId,
            'noPageSelected' => false,
            'logEntriesPerPage' => $logEntriesPerPage,
            'showResultLog' => $logRequest->showResultLog,
            'showFeVars' => $logRequest->showFeVars,
            'displayActions' => 1,
            'displayLogFilterConfig' => [
                'name' => 'displayLog',
                'currentValue' => $logRequest->logDisplay,
                'menuItems' => $this->backendModuleMenu['displayLog'],
                'scriptUrl' => $this->backendModuleScriptUrlService->buildScriptUrl(
                    $request,
                    'displayLog',
                    $this->pageUid,
                    $queryParams
                ),
            ],
            'itemPerPageConfig' => [
                'name' => 'itemsPerPage',
                'currentValue' => $logRequest->itemsPerPage,
                'menuItems' => $this->backendModuleMenu['itemsPerPage'],
                'scriptUrl' => $this->backendModuleScriptUrlService->buildScriptUrl(
                    $request,
                    'itemsPerPage',
                    $this->pageUid,
                    $queryParams
                ),
            ],
            'showResultLogConfig' => [
                'name' => 'ShowResultLog',
                'currentValue' => $logRequest->showResultLog,
                'scriptUrl' => $this->backendModuleScriptUrlService->buildScriptUrl(
                    $request,
                    'ShowResultLog',
                    $this->pageUid,
                    $queryParams,
                    $queueDetailsQueryString
                ),
            ],
            'showFeVarsConfig' => [
                'name' => 'ShowFeVars',
                'currentValue' => $logRequest->showFeVars,
                'scriptUrl' => $this->backendModuleScriptUrlService->buildScriptUrl(
                    $request,
                    'ShowFeVars',
                    $this->pageUid,
                    $queryParams,
                    $queueDetailsQueryString
                ),
            ],
            'depthDropDownConfig' => [
                'name' => 'logDepth',
                'currentValue' => $logRequest->logDepth,
                'menuItems' => $this->backendModuleMenu['logDepth'],
                'scriptUrl' => $this->backendModuleScriptUrlService->buildScriptUrl(
                    $request,
                    'logDepth',
                    $this->pageUid,
                    $queryParams
                ),
            ],
        ]);
        return null;
    }

    /**
     * Keeps the shown queue entry when the result log or the frontend variables are switched on or off
     */
    private function getQueueDetailsQueryString(?int $queueIdToShow): string
    {
        return $queueIdToShow === null ? '' : '&qid_details=' . $queueIdToShow;
    }

    /**
     * The CSV download of the log entries, or a warning in the module if there are no entries to export
     *
     * @param list<array<string, mixed>> $csvRows
     */
    private function createCsvDownload(array $csvRows): ?ResponseInterface
    {
        if ($csvRows === []) {
            $this->moduleTemplate->addFlashMessage(
                $this->getLanguageService()->sL('crawler.messages:message.canNotExportEmptyQueueToCsvText'),
                severity: ContextualFeedbackSeverity::WARNING
            );
            return null;
        }
        return $this->crawlerLogCsvDownload->createResponse($csvRows);
    }

    private function getBackendModuleUrl(): UriInterface
    {
        return $this->urlBuilder->getBackendModuleUrl([], self::BACKEND_MODULE);
    }
}
