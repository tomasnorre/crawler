<?php

declare(strict_types=1);

namespace AOE\Crawler\Controller\Backend\Helper;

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
 * LICEAOE\Crawler\Controller\Backend\HelperE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use AOE\Crawler\Controller\Backend\Value\CrawlerLogMenu;
use AOE\Crawler\Controller\Backend\Value\CrawlerLogRequest;
use AOE\Crawler\Service\BackendModuleScriptUrlService;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;

/**
 * Builds the drop-downs and checkboxes of the Crawler log, which filter the shown log entries.
 *
 * @internal
 */
final readonly class CrawlerLogMenuBuilder
{
    public function __construct(
        private BackendModuleScriptUrlService $backendModuleScriptUrlService,
    ) {
    }

    /**
     * The menus by the name of their template variable
     *
     * @param array<string, array<array-key, string>> $menuItems The labels of the drop-downs, by request parameter
     * @return array<string, CrawlerLogMenu>
     * @throws RouteNotFoundException
     */
    public function buildMenus(
        ServerRequestInterface $request,
        int $pageUid,
        CrawlerLogRequest $logRequest,
        array $menuItems
    ): array {
        return [
            'displayLogFilterConfig' => new CrawlerLogMenu(
                'displayLog',
                $logRequest->logDisplay,
                $this->getScriptUrl($request, $pageUid, $logRequest, 'displayLog'),
                $menuItems['displayLog'] ?? []
            ),
            'itemPerPageConfig' => new CrawlerLogMenu(
                'itemsPerPage',
                $logRequest->itemsPerPage,
                $this->getScriptUrl($request, $pageUid, $logRequest, 'itemsPerPage'),
                $menuItems['itemsPerPage'] ?? []
            ),
            'showResultLogConfig' => new CrawlerLogMenu(
                'ShowResultLog',
                $logRequest->showResultLog,
                $this->getScriptUrl($request, $pageUid, $logRequest, 'ShowResultLog', keepsShownQueueEntry: true)
            ),
            'showFeVarsConfig' => new CrawlerLogMenu(
                'ShowFeVars',
                $logRequest->showFeVars,
                $this->getScriptUrl($request, $pageUid, $logRequest, 'ShowFeVars', keepsShownQueueEntry: true)
            ),
            'depthDropDownConfig' => new CrawlerLogMenu(
                'logDepth',
                $logRequest->logDepth,
                $this->getScriptUrl($request, $pageUid, $logRequest, 'logDepth'),
                $menuItems['logDepth'] ?? []
            ),
        ];
    }

    /**
     * The URL the module navigates to when the value of the menu changes. The drop-downs go back to the list of
     * entries, the checkboxes keep the shown queue entry.
     *
     * @throws RouteNotFoundException
     */
    private function getScriptUrl(
        ServerRequestInterface $request,
        int $pageUid,
        CrawlerLogRequest $logRequest,
        string $menuName,
        bool $keepsShownQueueEntry = false
    ): string {
        $queueDetailsQueryString = '';
        if ($keepsShownQueueEntry && $logRequest->queueIdToShow !== null) {
            $queueDetailsQueryString = '&qid_details=' . $logRequest->queueIdToShow;
        }

        return $this->backendModuleScriptUrlService->buildScriptUrl(
            $request,
            $menuName,
            $pageUid,
            $this->getCurrentValues($logRequest),
            $queueDetailsQueryString
        );
    }

    /**
     * @return array<string, int|string>
     */
    private function getCurrentValues(CrawlerLogRequest $logRequest): array
    {
        return [
            'setID' => $logRequest->setId,
            'displayLog' => $logRequest->logDisplay,
            'itemsPerPage' => $logRequest->itemsPerPage,
            'ShowFeVars' => (int) $logRequest->showFeVars,
            'ShowResultLog' => (int) $logRequest->showResultLog,
            'logDepth' => $logRequest->logDepth,
        ];
    }
}
