<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Controller\Backend\Helper;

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

use AOE\Crawler\Controller\Backend\Helper\BackendModuleUrlBuilder;
use AOE\Crawler\Controller\Backend\Helper\CrawlerLogMenuBuilder;
use AOE\Crawler\Controller\Backend\Value\CrawlerLogMenu;
use AOE\Crawler\Controller\Backend\Value\CrawlerLogRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(CrawlerLogMenuBuilder::class)]
final class CrawlerLogMenuBuilderTest extends UnitTestCase
{
    private const MENU_ITEMS = [
        'displayLog' => [
            'all' => 'All',
            'pending' => 'Pending',
        ],
        'itemsPerPage' => [
            10 => '10',
            50 => '50',
        ],
        'logDepth' => [
            0 => 'This page',
            1 => '1 level',
        ],
    ];

    #[Test]
    public function buildsTheDropDownsWithTheirCurrentValueAndMenuItems(): void
    {
        $menus = $this->buildMenus(new CrawlerLogRequest(logDisplay: 'pending', itemsPerPage: 50, logDepth: 1));

        self::assertEquals(
            new CrawlerLogMenu('displayLog', 'pending', 'displayLog|5|', self::MENU_ITEMS['displayLog']),
            $menus['displayLogFilterConfig']
        );
        self::assertEquals(
            new CrawlerLogMenu('itemsPerPage', 50, 'itemsPerPage|5|', self::MENU_ITEMS['itemsPerPage']),
            $menus['itemPerPageConfig']
        );
        self::assertEquals(
            new CrawlerLogMenu('logDepth', 1, 'logDepth|5|', self::MENU_ITEMS['logDepth']),
            $menus['depthDropDownConfig']
        );
    }

    #[Test]
    public function buildsTheCheckboxesWithTheirCurrentValue(): void
    {
        $menus = $this->buildMenus(new CrawlerLogRequest(showResultLog: true));

        self::assertEquals(
            new CrawlerLogMenu('ShowResultLog', true, 'ShowResultLog|5|'),
            $menus['showResultLogConfig']
        );
        self::assertEquals(new CrawlerLogMenu('ShowFeVars', false, 'ShowFeVars|5|'), $menus['showFeVarsConfig']);
    }

    #[Test]
    public function onlyTheCheckboxesKeepTheShownQueueEntry(): void
    {
        $menus = $this->buildMenus(new CrawlerLogRequest(queueIdToShow: 12));

        self::assertSame('ShowResultLog|5|&qid_details=12', $menus['showResultLogConfig']->scriptUrl);
        self::assertSame('ShowFeVars|5|&qid_details=12', $menus['showFeVarsConfig']->scriptUrl);
        self::assertSame('displayLog|5|', $menus['displayLogFilterConfig']->scriptUrl);
        self::assertSame('itemsPerPage|5|', $menus['itemPerPageConfig']->scriptUrl);
        self::assertSame('logDepth|5|', $menus['depthDropDownConfig']->scriptUrl);
    }

    #[Test]
    public function handsTheCurrentValuesOfAllMenusToTheMenuUrls(): void
    {
        $request = new ServerRequest();
        $backendModuleUrlBuilder = $this->createMock(BackendModuleUrlBuilder::class);
        $backendModuleUrlBuilder->expects(self::exactly(5))->method('buildMenuUrl')->with(
            $request,
            self::anything(),
            5,
            [
                'setID' => 3,
                'displayLog' => 'finished',
                'itemsPerPage' => 50,
                'ShowFeVars' => 1,
                'ShowResultLog' => 0,
                'logDepth' => 2,
            ],
            self::anything()
        )->willReturn('url');

        (new CrawlerLogMenuBuilder($backendModuleUrlBuilder))->buildMenus($request, 5, new CrawlerLogRequest(
            setId: 3,
            logDisplay: 'finished',
            itemsPerPage: 50,
            showFeVars: true,
            logDepth: 2,
        ), self::MENU_ITEMS);
    }

    /**
     * Builds the menus with menu URLs made of the menu name, the page uid and the additional query string
     *
     * @return array<string, CrawlerLogMenu>
     */
    private function buildMenus(CrawlerLogRequest $logRequest): array
    {
        $backendModuleUrlBuilder = $this->createStub(BackendModuleUrlBuilder::class);
        $backendModuleUrlBuilder->method('buildMenuUrl')->willReturnCallback(
            static fn (
                ServerRequestInterface $request,
                string $menuName,
                int $pageUid,
                array $currentValues,
                string $additionalQueryString = ''
            ): string => $menuName . '|' . $pageUid . '|' . $additionalQueryString
        );

        return (new CrawlerLogMenuBuilder($backendModuleUrlBuilder))
            ->buildMenus(new ServerRequest(), 5, $logRequest, self::MENU_ITEMS);
    }
}
