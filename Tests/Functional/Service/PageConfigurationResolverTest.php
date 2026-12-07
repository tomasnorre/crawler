<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Service;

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

use AOE\Crawler\Domain\Repository\ConfigurationRepository;
use AOE\Crawler\Service\ConfigurationService;
use AOE\Crawler\Service\PageConfigurationResolver;
use AOE\Crawler\Service\PageSkipReasonResolver;
use AOE\Crawler\Tests\Functional\BackendRequestTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(PageConfigurationResolver::class)]
class PageConfigurationResolverTest extends FunctionalTestCase
{
    use BackendRequestTestTrait;

    protected array $coreExtensionsToLoad = ['info', 'seo'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    private PageConfigurationResolver $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setupBackendRequest();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tx_crawler_configuration.csv');

        $this->subject = new PageConfigurationResolver(
            $this->get(PageSkipReasonResolver::class),
            $this->get(ConfigurationService::class),
            new ConfigurationRepository(GeneralUtility::makeInstance(ConnectionPool::class)),
        );
    }

    #[Test]
    public function getConfigurationNamesForBranch(): void
    {
        $GLOBALS['BE_USER'] = $this->createStub(BackendUserAuthentication::class);
        $GLOBALS['BE_USER']->method('isAdmin')->willReturn(true);

        $configurationNames = $this->subject->getConfigurationNamesForBranch(5, 99);

        // sort is done as MySQL and SQLite doesn't sort the same way even though sorting is by "name ASC"
        sort($configurationNames);
        $expected = [
            'default',
            'Not hidden or deleted',
            'Not hidden or deleted - uid 5',
            'Not hidden or deleted - uid 6',
        ];
        sort($expected);

        self::assertSame($expected, $configurationNames);
    }

    #[Test]
    public function getPageTSconfigForIdHookChangesPageTSconfig(): void
    {
        $GLOBALS['BE_USER'] = $this->createStub(BackendUserAuthentication::class);
        $GLOBALS['BE_USER']->method('isAdmin')->willReturn(true);
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['getPageTSconfigForId'][] =
            static function (array &$params): void {
                $params['pageTSConfig']['tx_crawler.']['crawlerCfg.']['paramSets.']['fromHook_' . $params['pageId'] . '.'] = [];
            };

        self::assertContains('fromHook_5', $this->subject->getConfigurationNamesForBranch(5, 0));
    }

    #[Test]
    public function processUrlsHookChangesConfigurations(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['processUrls'][] =
            static function (array &$params): void {
                $params['res']['fromHook'] = [
                    'subCfg' => [
                        'key' => 'fromHook',
                    ],
                    'URLs' => ['?id=5&fromHook=1'],
                ];
                $params['res']['notAConfiguration'] = 'ignored';
            };

        $configurations = $this->subject->getConfigurationsForPage(5);

        self::assertArrayNotHasKey('notAConfiguration', $configurations);
        self::assertSame('fromHook', $configurations['fromHook']->getName());
        self::assertSame(['?id=5&fromHook=1'], $configurations['fromHook']->queryStrings);
    }

    #[Test]
    public function getConfigurationsForPageReadsPageTSconfigOfTheMountPointPage(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update(
            'pages',
            [
                'TSconfig' => 'tx_crawler.mountPointMarker = page 3',
            ],
            [
                'uid' => 3,
            ]
        );
        $markers = [];
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['getPageTSconfigForId'][] =
            static function (array &$params) use (&$markers): void {
                $markers[] = $params['pageTSConfig']['tx_crawler.']['mountPointMarker'] ?? null;
            };

        $this->subject->getConfigurationsForPage(5);
        $this->subject->getConfigurationsForPage(5, '5-3');

        self::assertSame([null, 'page 3'], $markers);
    }
}
