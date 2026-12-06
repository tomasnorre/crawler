<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Controller\Backend\Helper;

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

use AOE\Crawler\Controller\Backend\Helper\CrawlerLogPageTree;
use AOE\Crawler\Controller\Backend\Value\CrawlerLogPage;
use AOE\Crawler\Tests\Functional\LanguageServiceTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(CrawlerLogPageTree::class)]
#[CoversClass(CrawlerLogPage::class)]
final class CrawlerLogPageTreeTest extends FunctionalTestCase
{
    use LanguageServiceTestTrait;

    protected array $coreExtensionsToLoad = ['info', 'seo'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    protected function setUp(): void
    {
        parent::setUp();
        // The pages have a sorting, the order of sibling pages with the same sorting differs between the databases
        $this->importCSVDataSet(__DIR__ . '/Fixtures/pages.csv');
        $this->setupLanguageService();
    }

    /**
     * @param list<int> $expectedPageUids
     */
    #[DataProvider('pagesDataProvider')]
    #[Test]
    public function getPagesReturnsTheRootPageAndThePagesBelowItUpToTheDepth(
        int $rootPageUid,
        int $depth,
        array $expectedPageUids
    ): void {
        $this->createBackendUserWhoSeesAllPages();

        $pages = $this->get(CrawlerLogPageTree::class)->getPages($rootPageUid, $depth);

        self::assertSame($expectedPageUids, array_map(static fn (CrawlerLogPage $page): int => $page->pageUid, $pages));
    }

    public static function pagesDataProvider(): iterable
    {
        yield 'Only the root page' => [5, 0, [5]];
        yield 'Root page and its subpages' => [5, 1, [5, 7, 8]];
        yield 'Root page and two levels of subpages' => [5, 2, [5, 7, 9, 10, 8]];
        yield 'Page that does not exist' => [999, 0, []];
    }

    #[Test]
    public function getPagesReturnsTheIconAndTheEscapedTitleOfEachPage(): void
    {
        $this->createBackendUserWhoSeesAllPages();

        $pages = $this->get(CrawlerLogPageTree::class)->getPages(7, 0);

        self::assertCount(1, $pages);
        self::assertStringContainsString('<span class="t3js-icon', $pages[0]->titleHtml);
        self::assertStringEndsWith('Page 1.5.7 - Uid 7', $pages[0]->titleHtml);
    }

    private function createBackendUserWhoSeesAllPages(): void
    {
        $backendUser = $this->getMockBuilder(BackendUserAuthentication::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isAdmin', 'getTSConfig', 'getPagePermsClause', 'isInWebMount', 'backendCheckLogin'])
            ->getMock();
        $backendUser->method('getPagePermsClause')->willReturn('1=1');
        $backendUser->method('isInWebMount')->willReturn(1);
        $GLOBALS['BE_USER'] = $backendUser;
    }
}
