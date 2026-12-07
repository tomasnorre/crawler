<?php

declare(strict_types=1);

namespace AOE\Crawler\Service;

/*
 * (c) 2021 AOE GmbH <dev@aoe.com>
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
use AOE\Crawler\Event\ModifySkipPageEvent;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Tells why a page is not crawled
 *
 * @internal since v9.2.5
 */
class PageSkipReasonResolver
{
    public function __construct(
        private readonly EventDispatcher $eventDispatcher,
        private readonly PageRootlineProvider $pageRootlineProvider,
        private readonly ExtensionConfigurationProvider $extensionConfigurationProvider,
    ) {
    }

    /**
     * Returns why the page is not crawled, or null if it is crawled
     *
     * @param array<string, mixed> $pageRow
     */
    public function getSkipReason(array $pageRow): ?string
    {
        $extensionSettings = $this->extensionConfigurationProvider->getExtensionSettings();

        // if page is hidden
        if (!$extensionSettings->crawlHiddenPages && ($pageRow['hidden'] ?? false)) {
            return 'Because page is hidden';
        }

        if (in_array($pageRow['doktype'], $this->getDisallowedDokTypes(), true)) {
            return sprintf('Because doktype "%d" is not allowed', $pageRow['doktype']);
        }

        $excludedDoktypeReason = $this->getDeprecatedExcludeDoktypeReason($pageRow);
        if ($excludedDoktypeReason !== null) {
            return $excludedDoktypeReason;
        }

        $exclusionReason = $this->getExclusionReason((int) ($pageRow['uid'] ?? 0));
        if ($exclusionReason !== null) {
            return $exclusionReason;
        }

        $event = $this->eventDispatcher->dispatch(new ModifySkipPageEvent($pageRow));
        // The event is public API and keeps false for "not skipped"
        $skipReasonOfListeners = $event->isSkipped();
        return $skipReasonOfListeners === false ? null : $skipReasonOfListeners;
    }

    /**
     * Checks the "Exclude from crawling" page properties of the page and its parent pages.
     * A page is excluded if it is excluded itself, or if a parent page excludes its subpages too.
     *
     * @return string|null The reason, or null if the page is not excluded
     */
    public function getExclusionReason(int $pageUid): ?string
    {
        if ($pageUid === 0) {
            return null;
        }

        foreach ($this->pageRootlineProvider->getRootlineWithExclusionFields($pageUid) as $page) {
            $reason = $page['uid'] === $pageUid
                ? $this->getOwnExclusionReason($page)
                : $this->getParentExclusionReason($page);
            if ($reason !== null) {
                return $reason;
            }
        }
        return null;
    }

    /**
     * @param array{uid: int, tx_crawler_exclude: bool, tx_crawler_exclude_subpages: bool} $page
     */
    private function getOwnExclusionReason(array $page): ?string
    {
        if ($page[PageRootlineProvider::FIELD_EXCLUDE]) {
            return 'Because page is excluded from crawling';
        }
        return null;
    }

    /**
     * @param array{uid: int, tx_crawler_exclude: bool, tx_crawler_exclude_subpages: bool} $page
     */
    private function getParentExclusionReason(array $page): ?string
    {
        if ($page[PageRootlineProvider::FIELD_EXCLUDE] && $page[PageRootlineProvider::FIELD_EXCLUDE_SUBPAGES]) {
            return sprintf('Because parent page "%d" is excluded from crawling with its subpages', $page['uid']);
        }
        return null;
    }

    /**
     * @param array<string, mixed> $pageRow
     */
    private function getDeprecatedExcludeDoktypeReason(array $pageRow): ?string
    {
        $excludedDoktypes = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['excludeDoktype'] ?? [];
        if (!is_array($excludedDoktypes) || $excludedDoktypes === []) {
            return null;
        }

        trigger_error(
            'The setting $GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'crawler\'][\'excludeDoktype\'] '
            . 'is deprecated since crawler 14.0 and will be removed in crawler 15.0. '
            . 'Skip the pages with a listener of the PSR-14 event ' . ModifySkipPageEvent::class . ' instead.',
            E_USER_DEPRECATED
        );

        foreach ($excludedDoktypes as $key => $doktypeList) {
            if (GeneralUtility::inList($doktypeList, $pageRow['doktype'])) {
                return sprintf(
                    'Doktype "%d" was excluded by excludeDoktype configuration key "%s"',
                    $pageRow['doktype'],
                    $key
                );
            }
        }
        return null;
    }

    /**
     * @return list<int>
     */
    private function getDisallowedDokTypes(): array
    {
        return [
            PageRepository::DOKTYPE_LINK,
            PageRepository::DOKTYPE_SHORTCUT,
            PageRepository::DOKTYPE_SPACER,
            PageRepository::DOKTYPE_SYSFOLDER,
            PageRepository::DOKTYPE_BE_USER_SECTION,
        ];
    }
}
