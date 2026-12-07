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

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Http\ApplicationType;

/**
 * Builds the URLs of the backend modules of the crawler.
 *
 * Not final, so tests of its users can replace it, as it needs the backend routes.
 *
 * @internal
 */
class BackendModuleUrlBuilder
{
    public function __construct(
        private readonly UriBuilder $uriBuilder
    ) {
    }

    /**
     * Returns the URL of the module, with the query parameters of the current backend request, fx. the page id.
     *
     * @param array<string, mixed> $uriParameters Parameters to add to or replace in the URL
     *
     * @throws RouteNotFoundException
     */
    public function buildModuleUrl(array $uriParameters = [], string $module = 'web_site_crawler'): UriInterface
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;

        if ($request && ApplicationType::fromRequest($request)->isBackend()) {
            $currentQueryParams = $request->getQueryParams();
            $uriParameters = array_merge($currentQueryParams, $uriParameters);
        }

        return $this->uriBuilder->buildUriFromRoute($module, $uriParameters);
    }

    /**
     * Returns the URL a menu of the current module navigates to. It keeps the current values of the other menus,
     * and the backend replaces "${value}" with the value selected in the menu.
     *
     * @param array<array-key, mixed> $currentValues The current values of all menus, by their name
     *
     * @throws RouteNotFoundException
     */
    public function buildMenuUrl(
        ServerRequestInterface $request,
        string $menuName,
        int $pageUid,
        array $currentValues,
        string $additionalQueryString = ''
    ): string {
        $route = $request->getAttribute('route');
        if (!$route instanceof Route) {
            throw new \RuntimeException('The request has no backend route to build the menu URL from', 1763290800);
        }
        $moduleUrl = $this->uriBuilder->buildUriFromRoute($route->getOption('_identifier'), [
            'id' => $pageUid,
        ]);

        return $moduleUrl
            . $additionalQueryString
            . $this->buildQueryStringWithout($menuName, $currentValues)
            . '&' . $menuName . '=${value}';
    }

    /**
     * Builds the query string of the values, without the one of the given name
     *
     * @param array<array-key, mixed> $values
     */
    private function buildQueryStringWithout(string $nameToRemove, array $values): string
    {
        $queryString = '';
        unset($values[$nameToRemove]);
        foreach ($values as $name => $value) {
            $queryString .= "&{$name}={$value}";
        }
        return $queryString;
    }
}
