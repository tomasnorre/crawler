<?php

declare(strict_types=1);

namespace AOE\Crawler\Controller\Backend\Helper;

/*
 * (c) 2020 AOE GmbH <dev@aoe.com>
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

use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Http\ApplicationType;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * @internal since v9.2.5
 */
class UrlBuilder
{
    /**
     * These parameters belong to the click that sent them. Repeating them in other links would run
     * the action again, fx. flush the processes when the user clicks "Refresh".
     */
    private const PARAMETERS_NOT_TO_REPEAT = ['action', 'processListMode', 'qid_read'];

    /**
     * Returns the URL to the module, including the query parameters of the current request,
     * except those that must not be repeated.
     *
     * @param array $uriParameters optional parameters to add to the URL
     *
     * @throws RouteNotFoundException
     */
    public static function getBackendModuleUrl(
        array $uriParameters = [],
        string $module = 'web_site_crawler'
    ): UriInterface {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;

        if ($request && ApplicationType::fromRequest($request)->isBackend()) {
            $parametersToKeep = array_diff_key(
                $request->getQueryParams(),
                array_flip(self::PARAMETERS_NOT_TO_REPEAT)
            );
            $uriParameters = array_merge($parametersToKeep, $uriParameters);
        }

        $uriBuilder = GeneralUtility::makeInstance(UriBuilder::class);
        return $uriBuilder->buildUriFromRoute($module, $uriParameters);
    }
}
