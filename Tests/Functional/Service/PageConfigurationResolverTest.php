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
use AOE\Crawler\Event\ModifyPageTSconfigEvent;
use AOE\Crawler\Service\ConfigurationService;
use AOE\Crawler\Service\PageConfigurationResolver;
use AOE\Crawler\Service\PageSkipReasonResolver;
use AOE\Crawler\Service\PageTSconfigModifier;
use AOE\Crawler\Tests\Functional\BackendRequestTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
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

        $this->subject = $this->createSubject($this->get(EventDispatcher::class));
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
    public function modifyPageTSconfigEventChangesPageTSconfig(): void
    {
        $GLOBALS['BE_USER'] = $this->createStub(BackendUserAuthentication::class);
        $GLOBALS['BE_USER']->method('isAdmin')->willReturn(true);
        $subject = $this->createSubject($this->createEventDispatcher(
            static function (ModifyPageTSconfigEvent $event): void {
                $pageTSconfig = $event->getPageTSconfig();
                $pageTSconfig['tx_crawler.']['crawlerCfg.']['paramSets.']['fromEvent_' . $event->getPageUid() . '.'] = [];
                $event->setPageTSconfig($pageTSconfig);
            }
        ));

        self::assertContains('fromEvent_5', $subject->getConfigurationNamesForBranch(5, 0));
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
        $subject = $this->createSubject($this->createEventDispatcher(
            static function (ModifyPageTSconfigEvent $event) use (&$markers): void {
                $markers[] = $event->getPageTSconfig()['tx_crawler.']['mountPointMarker'] ?? null;
            }
        ));

        $subject->getConfigurationsForPage(5);
        $subject->getConfigurationsForPage(5, '5-3');

        self::assertSame([null, 'page 3'], $markers);
    }

    private function createSubject(EventDispatcher $eventDispatcher): PageConfigurationResolver
    {
        return new PageConfigurationResolver(
            $this->get(PageSkipReasonResolver::class),
            $this->get(ConfigurationService::class),
            new ConfigurationRepository(GeneralUtility::makeInstance(ConnectionPool::class)),
            new PageTSconfigModifier($eventDispatcher),
        );
    }

    /**
     * @param \Closure(ModifyPageTSconfigEvent): void $listener
     */
    private function createEventDispatcher(\Closure $listener): EventDispatcher
    {
        $eventDispatcher = $this->createStub(EventDispatcher::class);
        $eventDispatcher->method('dispatch')->willReturnCallback(
            static function (object $event) use ($listener): object {
                if ($event instanceof ModifyPageTSconfigEvent) {
                    $listener($event);
                }
                return $event;
            }
        );
        return $eventDispatcher;
    }
}
