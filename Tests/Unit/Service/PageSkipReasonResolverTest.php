<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Service;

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
use AOE\Crawler\Service\PageRootlineProvider;
use AOE\Crawler\Service\PageSkipReasonResolver;
use AOE\Crawler\Tests\Unit\DeprecationCollectorTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(ExtensionConfigurationProvider::class)]
#[CoversClass(ModifySkipPageEvent::class)]
#[CoversClass(PageSkipReasonResolver::class)]
class PageSkipReasonResolverTest extends UnitTestCase
{
    use DeprecationCollectorTrait;

    /**
     * The page tree of the exclusion tests, as uid => [pid, tx_crawler_exclude, tx_crawler_exclude_subpages]
     *
     *  Root (1)
     *  ├── Page1 (2)           excluded, subpages included
     *  │   ├── subpage1 (3)    included
     *  │   ├── subpage2 (4)    excluded with its subpages
     *  │   │   ├── subsubpage1 (5)  excluded by subpage2
     *  │   │   └── subsubpage2 (6)  excluded by subpage2
     *  │   │       └── subsubsubpage (7)  excluded by subpage2
     *  │   └── subpage3 (8)    included
     *  ├── Page2 (9)           included, "exclude subpages" set without "exclude"
     *  │   └── subpage4 (10)   included
     *  └── Page3 (11)          included
     */
    private const PAGE_TREE = [
        1 => [0, false, false],
        2 => [1, true, false],
        3 => [2, false, false],
        4 => [2, true, true],
        5 => [4, false, false],
        6 => [4, false, false],
        7 => [6, false, false],
        8 => [2, false, false],
        9 => [1, false, true],
        10 => [9, false, false],
        11 => [1, false, false],
    ];

    protected PageSkipReasonResolver $subject;

    protected bool $resetSingletonInstances = true;

    protected function setUp(): void
    {
        parent::setUp();
        $modifySkipPageEvent = new ModifySkipPageEvent([]);
        $modifySkipPageEvent->setSkipped(false);

        $mockedEventDispatcher = $this->createStub(EventDispatcher::class);
        $mockedEventDispatcher->method('dispatch')->willReturn($modifySkipPageEvent);

        $this->subject = new PageSkipReasonResolver(
            $mockedEventDispatcher,
            $this->createPageRootlineProviderStub(),
            $this->createExtensionConfigurationProvider()
        );
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['excludeDoktype']);
        parent::tearDown();
    }

    #[DataProvider('skipReasonDataProvider')]
    #[Test]
    public function getSkipReason(array $extensionSetting, array $pageRow, ?string $expected): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = $extensionSetting;

        self::assertSame($expected, $this->subject->getSkipReason($pageRow));
    }

    public static function skipReasonDataProvider(): iterable
    {
        yield 'Page of doktype 1 - Standard' => [
            'extensionSetting' => [],
            'pageRow' => [
                'doktype' => 1,
                'hidden' => 0,
            ],
            'expected' => null,
        ];

        yield 'Extension Setting empty and page is hidden' => [
            'extensionSetting' => [],
            'pageRow' => [
                'doktype' => 1,
                'hidden' => 1,
            ],
            'expected' => 'Because page is hidden',
        ];

        yield 'Extension Setting crawl hidden pages and page is hidden' => [
            'extensionSetting' => [
                'crawlHiddenPages' => true,
            ],
            'pageRow' => [
                'doktype' => 1,
                'hidden' => 1,
            ],
            'expected' => null,
        ];

        yield 'Extension Setting do not crawl hidden pages and page is hidden' => [
            'extensionSetting' => [
                'crawlHiddenPages' => false,
            ],
            'pageRow' => [
                'doktype' => 1,
                'hidden' => 1,
            ],
            'expected' => 'Because page is hidden',
        ];

        yield 'Extension Setting empty and hidden is not set for page' => [
            'extensionSetting' => [],
            'pageRow' => [
                'doktype' => 1,
            ],
            'expected' => null,
        ];

        yield 'Page of doktype 3 - External Url' => [
            'extensionSetting' => [],
            'pageRow' => [
                'doktype' => 3,
                'hidden' => 0,
            ],
            'expected' => 'Because doktype "3" is not allowed',
        ];

        yield 'Page of doktype 4 - Shortcut' => [
            'extensionSetting' => [],
            'pageRow' => [
                'doktype' => 4,
                'hidden' => 0,
            ],
            'expected' => 'Because doktype "4" is not allowed',
        ];

        yield 'Page of doktype 199 - Spacer' => [
            'extensionSetting' => [],
            'pageRow' => [
                'doktype' => 199,
                'hidden' => 0,
            ],
            'expected' => 'Because doktype "199" is not allowed',
        ];

        yield 'Page of doktype 254 - Folder' => [
            'extensionSetting' => [],
            'pageRow' => [
                'doktype' => 254,
                'hidden' => 0,
            ],
            'expected' => 'Because doktype "254" is not allowed',
        ];
    }

    #[DataProvider('deprecatedExcludeDoktypeDataProvider')]
    #[Test]
    #[WithoutErrorHandler]
    public function getSkipReasonWithDeprecatedExcludeDoktype(array $excludeDoktype, ?string $expected): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = [];
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['excludeDoktype'] = $excludeDoktype;

        $result = '';
        $deprecations = $this->collectDeprecations(function () use (&$result): void {
            $result = $this->subject->getSkipReason([
                'doktype' => 155,
                'hidden' => 0,
            ]);
        });

        self::assertSame([
            'The setting $GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'crawler\'][\'excludeDoktype\'] '
            . 'is deprecated since crawler 14.0 and will be removed in crawler 15.0. '
            . ('Skip the pages with a listener of the PSR-14 event ' . \AOE\Crawler\Event\ModifySkipPageEvent::class . ' instead.'),
        ], $deprecations);
        self::assertSame($expected, $result);
    }

    #[Test]
    #[WithoutErrorHandler]
    public function getSkipReasonTriggersNoDeprecationForAnEmptyExcludeDoktypeList(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = [];
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['excludeDoktype'] = [];

        $result = '';
        $deprecations = $this->collectDeprecations(function () use (&$result): void {
            $result = $this->subject->getSkipReason([
                'doktype' => 1,
                'hidden' => 0,
            ]);
        });

        self::assertSame([], $deprecations);
        self::assertNull($result);
    }

    public static function deprecatedExcludeDoktypeDataProvider(): iterable
    {
        yield 'Doktype is excluded' => [
            'excludeDoktype' => [
                'custom' => '155',
            ],
            'expected' => 'Doktype "155" was excluded by excludeDoktype configuration key "custom"',
        ];
        yield 'Doktype is in a list of excluded doktypes' => [
            'excludeDoktype' => [
                'other' => '150',
                'custom' => '154,155',
            ],
            'expected' => 'Doktype "155" was excluded by excludeDoktype configuration key "custom"',
        ];
        yield 'Doktype is not excluded' => [
            'excludeDoktype' => [
                'other' => '150',
            ],
            'expected' => null,
        ];
    }

    #[DataProvider('skipReasonForExcludedPagesDataProvider')]
    #[Test]
    public function getSkipReasonForExcludedPages(int $pageUid, ?string $expected): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = [];

        self::assertSame($expected, $this->subject->getSkipReason([
            'uid' => $pageUid,
            'doktype' => 1,
            'hidden' => 0,
        ]));
    }

    public static function skipReasonForExcludedPagesDataProvider(): iterable
    {
        yield 'Root page is included' => [1, null];
        yield 'Page excluded without its subpages is skipped' => [2, 'Because page is excluded from crawling'];
        yield 'Subpage of a page excluded without its subpages is included' => [3, null];
        yield 'Page excluded with its subpages is skipped' => [4, 'Because page is excluded from crawling'];
        yield 'Subpage of a page excluded with its subpages is skipped' => [
            5,
            'Because parent page "4" is excluded from crawling with its subpages',
        ];
        yield 'Second subpage of a page excluded with its subpages is skipped' => [
            6,
            'Because parent page "4" is excluded from crawling with its subpages',
        ];
        yield 'Page two levels below a page excluded with its subpages is skipped' => [
            7,
            'Because parent page "4" is excluded from crawling with its subpages',
        ];
        yield 'Sibling of a page excluded with its subpages is included' => [8, null];
        yield 'Page with "exclude subpages" but not excluded itself is included' => [9, null];
        yield 'Subpage of a page with "exclude subpages" but not excluded itself is included' => [10, null];
        yield 'Page without exclusion is included' => [11, null];
        yield 'Page without rootline is included' => [999, null];
    }

    /**
     * Used by the CrawlUrlHandler, which checks the exclusion again before crawling a queued URL
     */
    #[Test]
    public function getExclusionReasonReturnsTheReasonOfAParentPage(): void
    {
        self::assertSame(
            'Because parent page "4" is excluded from crawling with its subpages',
            $this->subject->getExclusionReason(6)
        );
        self::assertNull($this->subject->getExclusionReason(3));
    }

    #[Test]
    public function getSkipReasonReturnsExclusionBeforeDispatchingTheEvent(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = [];
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $eventDispatcher->expects(self::never())->method('dispatch');
        $subject = new PageSkipReasonResolver(
            $eventDispatcher,
            $this->createPageRootlineProviderStub(),
            $this->createExtensionConfigurationProvider()
        );

        self::assertSame(
            'Because page is excluded from crawling',
            $subject->getSkipReason([
                'uid' => 2,
                'doktype' => 1,
            ])
        );
    }

    #[Test]
    public function getSkipReasonReturnsTheSkipReasonOfTheEventListeners(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = [];
        $modifySkipPageEvent = new ModifySkipPageEvent([]);
        $modifySkipPageEvent->setSkipped('Skipped by a listener');
        $eventDispatcher = $this->createStub(EventDispatcher::class);
        $eventDispatcher->method('dispatch')->willReturn($modifySkipPageEvent);
        $subject = new PageSkipReasonResolver(
            $eventDispatcher,
            $this->createPageRootlineProviderStub(),
            $this->createExtensionConfigurationProvider()
        );

        self::assertSame('Skipped by a listener', $subject->getSkipReason([
            'uid' => 11,
            'doktype' => 1,
        ]));
    }

    #[DataProvider('pageRowsWithoutPageUidDataProvider')]
    #[Test]
    public function getSkipReasonDoesNotReadRootlineWithoutPageUid(array $pageRow): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = [];
        $pageRootlineProvider = $this->createMock(PageRootlineProvider::class);
        $pageRootlineProvider->expects(self::never())->method('getRootlineWithExclusionFields');
        $modifySkipPageEvent = new ModifySkipPageEvent([]);
        $modifySkipPageEvent->setSkipped(false);
        $eventDispatcher = $this->createStub(EventDispatcher::class);
        $eventDispatcher->method('dispatch')->willReturn($modifySkipPageEvent);
        $subject = new PageSkipReasonResolver(
            $eventDispatcher,
            $pageRootlineProvider,
            $this->createExtensionConfigurationProvider()
        );

        self::assertNull($subject->getSkipReason($pageRow));
    }

    public static function pageRowsWithoutPageUidDataProvider(): iterable
    {
        yield 'Page uid is missing' => [[
            'doktype' => 1,
        ]];
        yield 'Page uid is 0' => [[
            'uid' => 0,
            'doktype' => 1,
        ]];
    }

    /**
     * Returns the rootlines of PAGE_TREE, the way PageRootlineProvider does: the page itself first, the root page last
     */
    private function createPageRootlineProviderStub(): PageRootlineProvider
    {
        $pageRootlineProvider = $this->createStub(PageRootlineProvider::class);
        $pageRootlineProvider->method('getRootlineWithExclusionFields')->willReturnCallback(
            static function (int $pageId): array {
                $rootline = [];
                while (isset(self::PAGE_TREE[$pageId])) {
                    [$pid, $exclude, $excludeSubpages] = self::PAGE_TREE[$pageId];
                    $rootline[] = [
                        'uid' => $pageId,
                        'tx_crawler_exclude' => $exclude,
                        'tx_crawler_exclude_subpages' => $excludeSubpages,
                    ];
                    $pageId = $pid;
                }
                return $rootline;
            }
        );
        return $pageRootlineProvider;
    }

    /**
     * Reads the extension settings from $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler']
     */
    private function createExtensionConfigurationProvider(): ExtensionConfigurationProvider
    {
        return new ExtensionConfigurationProvider(new ExtensionConfiguration());
    }
}
