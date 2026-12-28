<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Controller\Backend\Helper;

/*
 * (c) 2026-     Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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

use AOE\Crawler\Controller\Backend\Helper\UrlBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(UrlBuilder::class)]
class UrlBuilderTest extends UnitTestCase
{
    private const MODULE = 'web_site_crawler_process';

    protected bool $resetSingletonInstances = true;

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    /**
     * @param array<string, string> $currentQueryParameters
     * @param array<string, string> $linkParameters
     * @param array<string, string> $expectedParameters
     */
    #[Test]
    #[DataProvider('linkParametersDataProvider')]
    public function getBackendModuleUrlBuildsUrlWithExpectedParameters(
        array $currentQueryParameters,
        array $linkParameters,
        array $expectedParameters
    ): void {
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://example.com/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withQueryParams($currentQueryParameters);

        $uri = new Uri('/typo3/module');
        $uriBuilder = $this->createMock(UriBuilder::class);
        $uriBuilder->expects(self::once())
            ->method('buildUriFromRoute')
            ->with(self::MODULE, self::identicalTo($expectedParameters))
            ->willReturn($uri);
        GeneralUtility::setSingletonInstance(UriBuilder::class, $uriBuilder);

        self::assertSame($uri, UrlBuilder::getBackendModuleUrl($linkParameters, self::MODULE));
    }

    /**
     * @return iterable<string, array<string, array<string, string>>>
     */
    public static function linkParametersDataProvider(): iterable
    {
        yield 'Filters of the current request are kept' => [
            'currentQueryParameters' => [
                'id' => '1',
                'displayLog' => 'pending',
            ],
            'linkParameters' => [],
            'expectedParameters' => [
                'id' => '1',
                'displayLog' => 'pending',
            ],
        ];
        yield 'Process action of the current request is not repeated' => [
            'currentQueryParameters' => [
                'id' => '1',
                'action' => 'flushProcess',
            ],
            'linkParameters' => [],
            'expectedParameters' => [
                'id' => '1',
            ],
        ];
        yield 'Re-crawl of the current request is not repeated' => [
            'currentQueryParameters' => [
                'id' => '1',
                'qid_read' => '42',
            ],
            'linkParameters' => [
                'qid_details' => '43',
            ],
            'expectedParameters' => [
                'id' => '1',
                'qid_details' => '43',
            ],
        ];
        yield 'Process list mode of the current request is not kept' => [
            'currentQueryParameters' => [
                'id' => '1',
                'processListMode' => 'detail',
            ],
            'linkParameters' => [
                'action' => 'flushProcess',
            ],
            'expectedParameters' => [
                'id' => '1',
                'action' => 'flushProcess',
            ],
        ];
        yield 'Parameters of the link itself are used' => [
            'currentQueryParameters' => [
                'id' => '1',
                'action' => 'flushProcess',
                'processListMode' => 'detail',
            ],
            'linkParameters' => [
                'action' => 'stopCrawling',
                'processListMode' => 'simple',
            ],
            'expectedParameters' => [
                'id' => '1',
                'action' => 'stopCrawling',
                'processListMode' => 'simple',
            ],
        ];
    }
}
