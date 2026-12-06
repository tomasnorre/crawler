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
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

use AOE\Crawler\Controller\Backend\Value\CrawlerLogPage;
use TYPO3\CMS\Backend\Tree\View\PageTreeView;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Finds the pages of the page tree the Crawler log shows the queue entries of.
 *
 * @internal
 */
final readonly class CrawlerLogPageTree
{
    /**
     * Keeps the log of a large page tree fast enough to show
     */
    public const MAX_PAGES = 1000;

    public function __construct(
        private IconFactory $iconFactory,
    ) {
    }

    /**
     * The root page and the pages below it up to the depth, that the backend user may see
     *
     * @return list<CrawlerLogPage>
     */
    public function getPages(int $rootPageUid, int $depth): array
    {
        $permissionClause = $this->getBackendUser()->getPagePermsClause(Permission::PAGE_SHOW);
        // A prototype, not a service, so it is created with makeInstance()
        $tree = GeneralUtility::makeInstance(PageTreeView::class);
        $tree->init('AND ' . $permissionClause);

        $rootPage = BackendUtility::readPageAccess($rootPageUid, $permissionClause);
        if (is_array($rootPage)) {
            $tree->tree[] = [
                'row' => $rootPage,
                'HTML' => $this->iconFactory->getIconForRecord('pages', $rootPage, IconSize::SMALL)->render(),
            ];
        }

        if ($depth > 0) {
            $tree->getTree($rootPageUid, $depth);
        }

        $pages = [];
        foreach (array_slice($tree->tree, 0, self::MAX_PAGES) as $treeItem) {
            $pages[] = new CrawlerLogPage(
                (int) $treeItem['row']['uid'],
                $treeItem['HTML'] . BackendUtility::getRecordTitle('pages', $treeItem['row'], true)
            );
        }
        return $pages;
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
