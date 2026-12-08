<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Service;

/*
 * (c) 2021 Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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
use AOE\Crawler\Configuration\ExtensionSettings;
use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Queue\CrawlRun;
use AOE\Crawler\Queue\CrawlUrlMessageDispatcher;
use AOE\Crawler\Queue\QueueEntryWriter;
use AOE\Crawler\Service\ExcludeStringExpander;
use AOE\Crawler\Service\PageConfigurationResolver;
use AOE\Crawler\Service\PageTreeUrlCollector;
use AOE\Crawler\Service\PageUrlBuilder;
use AOE\Crawler\Tests\Unit\FrozenClock;
use AOE\Crawler\Value\CrawlerConfiguration;
use AOE\Crawler\Value\ExpandedParameters;
use AOE\Crawler\Value\QueueRow;
use AOE\Crawler\Value\UrlListEntry;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Backend\Tree\View\PageTreeView;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[\PHPUnit\Framework\Attributes\CoversClass(PageTreeUrlCollector::class)]
final class PageTreeUrlCollectorTest extends UnitTestCase
{
    private const ROOT_PAGE_UID = 1;

    protected bool $resetSingletonInstances = true;

    /**
     * The uid and mount point of each page whose configurations were resolved, in order
     *
     * @var list<array{int, string}>
     */
    private array $resolvedPages = [];

    /**
     * Creates the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $configuration = [
            'maxCompileUrls' => '10000',
            'crawlHiddenPages' => '0',
            'enableTimeslot' => '1',
            'makeDirectRequests' => '0',
            'frontendBasePath' => '/',
            'cleanUpOldQueueEntries' => '1',
            'cleanUpProcessedAge' => '2',
            'cleanUpScheduledAge' => '7',
        ];
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = $configuration;
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getQueueRowsForPageShowsSkipMessageWhenPageHasNoConfigurations(): void
    {
        $pageTreeUrlCollector = $this->createCollectorForRows([], 'Because page is hidden');

        $expected = new QueueRow(
            pageTitle: 'Page title',
            pageTitleHTML: '<icon/>',
            message: ' (Because page is hidden)',
        );

        self::assertEquals(
            [$expected],
            $pageTreeUrlCollector->getQueueRowsForPage(new CrawlRun(0, 30), [
                'uid' => 5,
            ], 'Page title', '<icon/>')
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getQueueRowsForPageShowsEmptyMessageWhenPageHasNoConfigurationsAndIsNotSkipped(): void
    {
        $pageTreeUrlCollector = $this->createCollectorForRows([]);

        $expected = new QueueRow(pageTitle: 'Page title', pageTitleHTML: '<icon/>');

        self::assertEquals(
            [$expected],
            $pageTreeUrlCollector->getQueueRowsForPage(new CrawlRun(0, 30), [
                'uid' => 5,
            ], 'Page title', '<icon/>')
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getQueueRowsForPageMarksExcludedPages(): void
    {
        $pageTreeUrlCollector = $this->createCollectorForRows([
            'default' => $this->getConfiguration('default', [
                'exclude' => '3,5',
            ]),
        ]);

        $expected = new QueueRow(
            pageTitle: 'Page title',
            pageTitleHTML: '<icon/>',
            message: '(Page is excluded in this configuration)',
            configurationKey: 'default',
        );

        self::assertEquals(
            [$expected],
            $pageTreeUrlCollector->getQueueRowsForPage(new CrawlRun(0, 30), [
                'uid' => 5,
            ], 'Page title', '<icon/>')
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getQueueRowsForPageAddsOneRowPerConfiguration(): void
    {
        $procInstrParams = [
            'tx_indexedsearch_reindex.' => [
                'mode' => 'full',
            ],
        ];
        $pageTreeUrlCollector = $this->createCollectorForRows([
            'default' => $this->getConfiguration('default', [
                'userGroups' => '1,2',
                'procInstrFilter' => 'tx_indexedsearch_reindex',
                'procInstrParams.' => $procInstrParams,
            ], [
                'L' => ['0', '1'],
                'tx_news[news]' => ['<b>'],
            ], [
                'L' => '[0|1]',
                'S' => 'x',
            ]),
            'news' => $this->getConfiguration('news'),
        ]);

        $default = new QueueRow(
            pageTitle: 'Page title',
            pageTitleHTML: '<icon/>',
            configurationKey: 'default',
            configuredParameters: ['&L=[0|1]', '&S=x'],
            expandedParameters: new ExpandedParameters([
                'L' => ['0', '1'],
                'tx_news[news]' => ['<b>'],
            ]),
            urls: $this->getUrls('default'),
            options: ['User Groups: 1,2', 'ProcInstr: tx_indexedsearch_reindex'],
            processingInstructionParameters: $procInstrParams,
        );

        $news = new QueueRow(pageTitleHTML: '<icon/>', configurationKey: 'news', urls: $this->getUrls('news'));

        self::assertEquals(
            [$default, $news],
            $pageTreeUrlCollector->getQueueRowsForPage(new CrawlRun(0, 30, areQueueRowsRendered: true), [
                'uid' => 5,
            ], 'Page title', '<icon/>')
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getQueueRowsForPageKeepsNoExpandedParametersIfTheRowsAreNotRendered(): void
    {
        $pageTreeUrlCollector = $this->createCollectorForRows([
            'default' => $this->getConfiguration('default', expandedParameters: [
                'L' => ['0', '1'],
            ]),
        ]);

        $rows = $pageTreeUrlCollector->getQueueRowsForPage(new CrawlRun(0, 30), [
            'uid' => 5,
        ], 'Page title');

        self::assertEquals(new ExpandedParameters(), $rows[0]->expandedParameters);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getQueueRowsForPageListsNestedParametersOnePerEntry(): void
    {
        $pageTreeUrlCollector = $this->createCollectorForRows([
            'default' => $this->getConfiguration('default', parameters: [
                'tx_news' => [
                    'news' => '[1-3]',
                ],
                'q' => 'a&b c',
            ]),
        ]);

        $rows = $pageTreeUrlCollector->getQueueRowsForPage(new CrawlRun(0, 30), [
            'uid' => 5,
        ], 'Page title');

        self::assertSame(['&tx_news[news]=[1-3]', '&q=a&b c'], $rows[0]->configuredParameters);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getQueueRowsForPageOnlyShowsSelectedConfigurations(): void
    {
        $pageTreeUrlCollector = $this->createCollectorForRows([
            'default' => $this->getConfiguration('default'),
            'news' => $this->getConfiguration('news'),
        ]);
        $run = new CrawlRun(0, 30, configurationSelection: ['news']);

        $rows = $pageTreeUrlCollector->getQueueRowsForPage($run, [
            'uid' => 5,
        ], 'Page title');

        self::assertCount(1, $rows);
        self::assertSame('news', $rows[0]->configurationKey);
        self::assertSame('Page title', $rows[0]->pageTitle);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getQueueRowsForPageUsesNumericConfigurationKeysAsString(): void
    {
        $pageTreeUrlCollector = $this->createCollectorForRows([
            7 => $this->getConfiguration('seven'),
        ]);

        $rows = $pageTreeUrlCollector->getQueueRowsForPage(new CrawlRun(0, 30), [
            'uid' => 5,
        ], 'Page title');

        self::assertSame('7', $rows[0]->configurationKey);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getQueueRowsForPageResolvesConfigurationsWithMountPoint(): void
    {
        $pageConfigurationResolver = $this->createMock(PageConfigurationResolver::class);
        $pageConfigurationResolver->method('getSkipReason')->willReturn(null);
        $pageConfigurationResolver->expects(self::once())
            ->method('getConfigurationsForPage')
            ->with(5, '3-7')
            ->willReturn([]);

        $pageTreeUrlCollector = new PageTreeUrlCollector(
            $this->createStub(PageRepository::class),
            $this->createStub(IconFactory::class),
            new ExcludeStringExpander(),
            $pageConfigurationResolver,
            $this->createQueueEntryWriter(),
        );

        $pageTreeUrlCollector->getQueueRowsForPage(new CrawlRun(0, 30), [
            'uid' => 5,
        ], 'Page title', '', '3-7');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function collectAddsRowsOfEveryPageInTheTree(): void
    {
        $this->setUpBackendWithoutDatabase();
        $pageTree = $this->addPageTree([
            $this->getTreeItem(2, '<icon-2/>'),
            $this->getTreeItem(3, new class() implements \Stringable {
                public function __toString(): string
                {
                    return '<icon-3/>';
                }
            }),
        ]);
        $pageTree->expects(self::once())->method('getTree')->with(self::ROOT_PAGE_UID, 1, '');

        $rows = $this->createCollectorForTree([])->collect(self::ROOT_PAGE_UID, 1, new CrawlRun(0, 30));

        self::assertSame([[2, ''], [3, '']], $this->resolvedPages);
        self::assertSame(['<icon-2/>', '<icon-3/>'], $this->getPageTitleHTMLs($rows));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function collectDoesNotReadSubpagesWithDepthZero(): void
    {
        $this->setUpBackendWithoutDatabase();
        $pageTree = $this->addPageTree([$this->getTreeItem(2, '<icon-2/>')]);
        $pageTree->expects(self::never())->method('getTree');

        $rows = $this->createCollectorForTree([])->collect(self::ROOT_PAGE_UID, 0, new CrawlRun(0, 30));

        self::assertSame([], $rows);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function collectInitializesThePageTreeWithoutPermissionClauseWhenItIsEmpty(): void
    {
        $this->setUpBackendWithoutDatabase('');
        $this->addPageTree([], '');

        $this->createCollectorForTree([])->collect(self::ROOT_PAGE_UID, 1, new CrawlRun(0, 30));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function collectAddsMountedPagesBeforeTheMountPointPageWithoutOverlay(): void
    {
        $this->setUpBackendWithoutDatabase();
        $this->addPageTree([
            $this->getTreeItem(6, '<icon-6/>'),
            $this->getTreeItem(4, '<mount-point-icon/>', PageRepository::DOKTYPE_MOUNTPOINT),
            $this->getTreeItem(7, '<icon-7/>'),
        ]);
        $mountedPageTree = $this->addPageTree([$this->getTreeItem(2, '<icon-2/>'), $this->getTreeItem(3, '<icon-3/>')]);
        $mountedPageTree->expects(self::once())->method('getTree')->with(2, 1);

        $rows = $this->createCollectorForTree([
            4 => [
                'mount_pid' => '2',
                'mount_pid_ol' => 0,
            ],
        ])->collect(self::ROOT_PAGE_UID, 1, new CrawlRun(0, 30));

        // Without overlay, the mount point page is crawled as itself, outside of the mount point
        self::assertSame([[6, ''], [2, '2-4'], [3, '2-4'], [4, ''], [7, '']], $this->resolvedPages);
        self::assertSame(
            ['<icon-6/>', '<mount-point-icon/>', '<mount-point-icon/>', '<mount-point-icon/>', '<icon-7/>'],
            $this->getPageTitleHTMLs($rows)
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function collectAddsTheMountedPageInPlaceOfTheMountPointPageWithOverlay(): void
    {
        $this->setUpBackendWithoutDatabase();
        $this->addPageTree([$this->getTreeItem(5, '<mount-point-icon/>', PageRepository::DOKTYPE_MOUNTPOINT)]);
        $this->addPageTree([$this->getTreeItem(3, '<icon-3/>')]);

        $rows = $this->createCollectorForTree([
            5 => [
                'mount_pid' => '2',
                'mount_pid_ol' => 1,
            ],
        ])->collect(self::ROOT_PAGE_UID, 1, new CrawlRun(0, 30));

        self::assertSame([[3, '2-5'], [2, '2-5']], $this->resolvedPages);
        self::assertSame(['<mount-point-icon/>', '<mount-point-icon/>'], $this->getPageTitleHTMLs($rows));
    }

    /**
     * Without TCA, BackendUtility::readPageAccess() and getRecordTitle() don't query the database
     */
    private function setUpBackendWithoutDatabase(string $permissionClause = '1=1'): void
    {
        $backendUser = $this->createStub(BackendUserAuthentication::class);
        $backendUser->method('getPagePermsClause')->willReturn($permissionClause);
        $GLOBALS['BE_USER'] = $backendUser;

        $tcaSchemaFactory = $this->createStub(TcaSchemaFactory::class);
        $tcaSchemaFactory->method('has')->willReturn(false);
        $container = $this->createStub(ContainerInterface::class);
        $container->method('has')->willReturnCallback(static fn (string $id): bool => $id === TcaSchemaFactory::class);
        $container->method('get')->willReturn($tcaSchemaFactory);
        GeneralUtility::setContainer($container);
    }

    /**
     * Adds the next page tree GeneralUtility::makeInstance() returns, which reads the given tree items
     *
     * @param list<array{row: array<string, mixed>, HTML: string|\Stringable}> $treeItems
     */
    private function addPageTree(
        array $treeItems,
        string $expectedClause = 'AND 1=1'
    ): PageTreeView&\PHPUnit\Framework\MockObject\MockObject {
        $pageTree = $this->createMock(PageTreeView::class);
        $pageTree->expects(self::once())->method('init')->with($expectedClause);
        $pageTree->method('getTree')->willReturnCallback(static function () use ($pageTree, $treeItems): int {
            $pageTree->tree = $treeItems;
            return count($treeItems);
        });
        GeneralUtility::addInstance(PageTreeView::class, $pageTree);
        return $pageTree;
    }

    /**
     * @return array{row: array<string, mixed>, HTML: string|\Stringable}
     */
    private function getTreeItem(
        int $pageUid,
        string|\Stringable $pageTitleHTML,
        int $doktype = PageRepository::DOKTYPE_DEFAULT
    ): array {
        return [
            'row' => [
                'uid' => $pageUid,
                'doktype' => $doktype,
            ],
            'HTML' => $pageTitleHTML,
        ];
    }

    /**
     * A collector whose PageRepository returns the given mount point pages, by uid,
     * and that records the pages whose configurations are resolved
     *
     * @param array<int, array<string, mixed>> $mountPointPages
     */
    private function createCollectorForTree(array $mountPointPages): PageTreeUrlCollector
    {
        $pageRepository = $this->createStub(PageRepository::class);
        $pageRepository->method('getPage')->willReturnCallback(
            static fn (int $pageUid): array => $mountPointPages[$pageUid]
        );

        $pageConfigurationResolver = $this->createStub(PageConfigurationResolver::class);
        $pageConfigurationResolver->method('getSkipReason')->willReturn(null);
        $pageConfigurationResolver->method('getConfigurationsForPage')->willReturnCallback(
            function (int $pageUid, string $mountPoint): array {
                $this->resolvedPages[] = [$pageUid, $mountPoint];
                return [];
            }
        );

        return new PageTreeUrlCollector(
            $pageRepository,
            $this->createStub(IconFactory::class),
            new ExcludeStringExpander(),
            $pageConfigurationResolver,
            $this->createQueueEntryWriter(),
        );
    }

    /**
     * @param list<QueueRow> $rows
     * @return list<string>
     */
    private function getPageTitleHTMLs(array $rows): array
    {
        return array_map(static fn (QueueRow $row): string => $row->pageTitleHTML, $rows);
    }

    private function createCollectorForRows(
        array $configurations,
        ?string $skipReason = null
    ): PageTreeUrlCollector {
        $pageConfigurationResolver = $this->createStub(PageConfigurationResolver::class);
        $pageConfigurationResolver->method('getSkipReason')->willReturn($skipReason);
        $pageConfigurationResolver->method('getConfigurationsForPage')->willReturn($configurations);

        return new PageTreeUrlCollector(
            $this->createStub(PageRepository::class),
            $this->createStub(IconFactory::class),
            new ExcludeStringExpander(),
            $pageConfigurationResolver,
            $this->createQueueEntryWriter(),
        );
    }

    /**
     * A QueueEntryWriter that builds the URL "https://example.com/?<query>" of each query of a configuration
     */
    private function createQueueEntryWriter(): QueueEntryWriter
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['ddmmyy'] = 'Y-m-d';
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['hhmm'] = 'H:i';

        $pageUrlBuilder = $this->createStub(PageUrlBuilder::class);
        $pageUrlBuilder->method('buildUrl')->willReturnCallback(
            static fn (int $pageId, string $query): UriInterface => new Uri('https://example.com/?' . $query)
        );

        $extensionConfigurationProvider = $this->createStub(ExtensionConfigurationProvider::class);
        $extensionConfigurationProvider->method('getExtensionSettings')->willReturn(new ExtensionSettings());

        return new QueueEntryWriter(
            $this->createStub(QueueRepository::class),
            $this->createStub(EventDispatcherInterface::class),
            $pageUrlBuilder,
            $this->createStub(CrawlUrlMessageDispatcher::class),
            $extensionConfigurationProvider,
            new FrozenClock(0),
        );
    }

    /**
     * The URL list QueueEntryWriter->addUrlsOfConfiguration() returns for the URL of a configuration, scheduled to 0
     *
     * @return list<UrlListEntry>
     */
    private function getUrls(string $configurationKey): array
    {
        return [UrlListEntry::scheduled('https://example.com/?config=' . $configurationKey, 0)];
    }

    private function getConfiguration(
        string $key,
        array $settings = [],
        array $expandedParameters = [],
        array $parameters = []
    ): CrawlerConfiguration {
        return new CrawlerConfiguration(
            settings: [
                'key' => $key,
                ...$settings,
            ],
            parameters: $parameters,
            expandedParameters: $expandedParameters,
            queryStrings: ['config=' . $key],
        );
    }
}
