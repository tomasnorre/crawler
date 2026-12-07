<?php

declare(strict_types=1);

namespace AOE\Crawler\Service;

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

use AOE\Crawler\Event\ModifyPageTSconfigEvent;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Lets integrators change the page TSconfig that the crawler reads its configurations from.
 *
 * @internal
 */
final class PageTSconfigModifier
{
    public function __construct(
        private readonly EventDispatcher $eventDispatcher,
    ) {
    }

    /**
     * @param array<array-key, mixed> $pageTSconfig
     * @return array<array-key, mixed>
     */
    public function modify(int $pageUid, array $pageTSconfig): array
    {
        $pageTSconfig = $this->runDeprecatedHooks($pageUid, $pageTSconfig);

        $event = $this->eventDispatcher->dispatch(new ModifyPageTSconfigEvent($pageUid, $pageTSconfig));
        return $event->getPageTSconfig();
    }

    /**
     * @param array<array-key, mixed> $pageTSconfig
     * @return array<array-key, mixed>
     */
    private function runDeprecatedHooks(int $pageUid, array $pageTSconfig): array
    {
        $hooks = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['getPageTSconfigForId'] ?? [];
        if (!is_array($hooks) || $hooks === []) {
            return $pageTSconfig;
        }

        trigger_error(
            'The hook $GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'crawler\'][\'getPageTSconfigForId\'] '
            . 'is deprecated since crawler 14.0 and will be removed in crawler 15.0. '
            . 'Use the PSR-14 event ' . ModifyPageTSconfigEvent::class . ' instead.',
            E_USER_DEPRECATED
        );

        $params = [
            'pageId' => $pageUid,
            'pageTSConfig' => $pageTSconfig,
        ];
        foreach ($hooks as $userFunction) {
            GeneralUtility::callUserFunction($userFunction, $params, $this);
        }
        return $params['pageTSConfig'];
    }
}
