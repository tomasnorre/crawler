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

use AOE\Crawler\Domain\Repository\QueueRepository;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Finds the queue entries of the pages the backend user may see, like the list of the Crawler log does.
 *
 * @internal
 *
 * @psalm-api Created by the dependency injection
 */
final class AccessibleQueueEntryFinder
{
    public function __construct(
        private readonly QueueRepository $queueRepository
    ) {
    }

    /**
     * Returns null if the entry does not exist or the backend user may not see its page.
     * Entries without a page are only accessible to admins.
     */
    public function findQueueEntry(int $queueId): ?array
    {
        $queueEntry = $this->queueRepository->getQueueEntriesByQid($queueId, true);
        if ($queueEntry === false) {
            return null;
        }
        $permissionClause = $this->getBackendUser()->getPagePermsClause(Permission::PAGE_SHOW);
        $isPageAccessible = BackendUtility::readPageAccess($queueEntry['page_id'], $permissionClause) !== false;
        return $isPageAccessible ? $queueEntry : null;
    }

    private function getBackendUser(): BackendUserAuthentication
    {
        return $GLOBALS['BE_USER'];
    }
}
