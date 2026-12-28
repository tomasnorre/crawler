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

use AOE\Crawler\Controller\Backend\Helper\BackendModuleUrlBuilder;
use AOE\Crawler\Controller\Backend\Helper\CrawlerLogCsvDownload;
use AOE\Crawler\Controller\Backend\Helper\CrawlerLogMenuBuilder;
use AOE\Crawler\Controller\Backend\Helper\CrawlerLogPageTree;
use AOE\Crawler\Controller\Backend\Helper\CrawlerLogRowBuilder;
use AOE\Crawler\Controller\Backend\Interface\BackendModuleControllerInterface;
use AOE\Crawler\Controller\Backend\Value\CrawlerLogRequest;
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Queue\CrawlPriority;
use AOE\Crawler\Queue\CrawlUrlMessageDispatcher;
use AOE\Crawler\Queue\Message\CrawlUrlMessage;
use AOE\Crawler\Value\CrawlResult;
use AOE\Crawler\Value\QueueEntry;
use AOE\Crawler\Value\QueueFilter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\Utility\DebugUtility;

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
        private readonly CrawlerLogPageTree $crawlerLogPageTree,
        private readonly CrawlUrlMessageDispatcher $crawlUrlMessageDispatcher,
        private readonly CrawlerLogRowBuilder $crawlerLogRowBuilder,
        private readonly CrawlerLogMenuBuilder $crawlerLogMenuBuilder,
        private readonly BackendModuleUrlBuilder $backendModuleUrlBuilder,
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
        $queueEntry = $this->findAccessibleQueueEntry($queueId);
        if (!$queueEntry instanceof QueueEntry) {
            return [[], CrawlerLogRowBuilder::STATUS_NOT_CRAWLED];
        }
        return $this->decodeQueueEntry($queueEntry, $showResultLog);
    }

    /**
     * Returns the queue entry only if the backend user may see its page, like the list of log entries does.
     * Entries without a page are only accessible to admins.
     */
    private function findAccessibleQueueEntry(int $queueId): ?QueueEntry
    {
        $queueEntry = $this->queueRepository->findQueueEntry($queueId);
        if (!$queueEntry instanceof QueueEntry) {
            return null;
        }
        $permissionClause = $this->getBackendUserAuthentication()->getPagePermsClause(Permission::PAGE_SHOW);
        $isPageAccessible = BackendUtility::readPageAccess($queueEntry->pageId, $permissionClause) !== false;
        return $isPageAccessible ? $queueEntry : null;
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
        return [$row, $result?->getStatus() ?? CrawlerLogRowBuilder::STATUS_NOT_CRAWLED];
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
        if ($queueId === null || !$this->findAccessibleQueueEntry($queueId) instanceof QueueEntry) {
            return;
        }
        $this->crawlUrlMessageDispatcher->dispatch(new CrawlUrlMessage($queueId, true), priority: CrawlPriority::High);
    }

    /**
     * Returns the log entries per page and the CSV rows of the selected page tree
     *
     * @return array{0: list<non-empty-list<array<string, mixed>>>, 1: list<array<string, mixed>>}
     */
    private function getLogEntriesForPageTree(CrawlerLogRequest $logRequest): array
    {
        $queueFilter = new QueueFilter($logRequest->logDisplay);

        if ($logRequest->isFlushRequested) {
            $this->queueRepository->flushQueue($queueFilter);
        }

        $logEntriesPerPage = [];
        $csvData = [];
        foreach ($this->crawlerLogPageTree->getPages($this->pageUid, $logRequest->logDepth) as $page) {
            $logEntriesForPage = $this->queueRepository->findQueueEntriesForPage(
                $page->pageUid,
                $logRequest->itemsPerPage,
                $queueFilter
            );

            [$logEntriesPerPage[], $csvRows] = $this->crawlerLogRowBuilder->buildRowsForPage(
                $logEntriesForPage,
                $logRequest->setId,
                $page->titleHtml,
                $logRequest->showResultLog,
                $logRequest->showFeVars,
                $logRequest->isCsvExportRequested
            );
            array_push($csvData, ...$csvRows);
        }

        return [$logEntriesPerPage, $csvData];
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
            [$logEntriesPerPage, $csvData] = $this->getLogEntriesForPageTree($logRequest);
            $this->moduleTemplate->assign('logEntriesPerPage', $logEntriesPerPage);
        }

        if ($logRequest->isCsvExportRequested) {
            $csvDownload = $this->createCsvDownload($csvData);
            if ($csvDownload instanceof ResponseInterface) {
                return $csvDownload;
            }
        }

        $this->moduleTemplate->assignMultiple(
            $this->crawlerLogMenuBuilder->buildMenus($request, $this->pageUid, $logRequest, $this->backendModuleMenu)
        );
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
        ]);
        return null;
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
        return $this->backendModuleUrlBuilder->buildModuleUrl([], self::BACKEND_MODULE);
    }
}
