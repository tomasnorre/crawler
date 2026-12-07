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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(BackendModuleUrlBuilder::class)]
final class BackendModuleUrlBuilderTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    #[Test]
    public function buildModuleUrlBuildsUriForDefaultModuleWithoutRequest(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        $uri = new Uri('/typo3/module/web/site/crawler');
        $subject = new BackendModuleUrlBuilder($this->createUriBuilderExpectingCall('web_site_crawler', [
            'foo' => 'bar',
        ], $uri));

        self::assertSame($uri, $subject->buildModuleUrl([
            'foo' => 'bar',
        ]));
    }

    #[Test]
    public function buildModuleUrlMergesQueryParametersOfBackendRequest(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://example.com/typo3/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withQueryParams([
                'id' => 5,
                'foo' => 'from-request',
            ]);
        $uri = new Uri('/typo3/module/other');
        $subject = new BackendModuleUrlBuilder($this->createUriBuilderExpectingCall('other_module', [
            'id' => 5,
            'foo' => 'from-parameters',
            'bar' => 'baz',
        ], $uri));

        self::assertSame($uri, $subject->buildModuleUrl([
            'foo' => 'from-parameters',
            'bar' => 'baz',
        ], 'other_module'));
    }

    #[Test]
    public function buildModuleUrlIgnoresQueryParametersOfFrontendRequest(): void
    {
        $GLOBALS['TYPO3_REQUEST'] = (new ServerRequest('https://example.com/'))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE)
            ->withQueryParams([
                'id' => 5,
            ]);
        $uri = new Uri('/typo3/module/web/site/crawler');
        $subject = new BackendModuleUrlBuilder($this->createUriBuilderExpectingCall('web_site_crawler', [], $uri));

        self::assertSame($uri, $subject->buildModuleUrl());
    }

    #[DataProvider('buildMenuUrlDataProvider')]
    #[Test]
    public function buildMenuUrlReplacesValueOfTheMenuInTheCurrentValues(
        array $currentValues,
        string $additionalQueryString,
        string $expected
    ): void {
        $uriBuilder = $this->createMock(UriBuilder::class);
        $uriBuilder->expects(self::once())->method('buildUriFromRoute')->with('web_site_crawler_log', [
            'id' => 5,
        ])->willReturn(new Uri('/typo3/module/crawler/log?id=5'));
        $request = (new ServerRequest())->withAttribute('route', new Route('/module/crawler/log', [
            '_identifier' => 'web_site_crawler_log',
        ]));

        self::assertSame(
            $expected,
            (new BackendModuleUrlBuilder($uriBuilder))->buildMenuUrl(
                $request,
                'displayLog',
                5,
                $currentValues,
                $additionalQueryString
            )
        );
    }

    #[Test]
    public function buildMenuUrlThrowsExceptionIfRequestHasNoRoute(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1763290800);

        $subject = new BackendModuleUrlBuilder($this->createStub(UriBuilder::class));
        $subject->buildMenuUrl(new ServerRequest(), 'displayLog', 5, []);
    }

    public static function buildMenuUrlDataProvider(): iterable
    {
        yield 'No query parameters' => [[], '', '/typo3/module/crawler/log?id=5&displayLog=${value}'];
        yield 'Value of the menu is removed from the current values' => [
            [
                'setID' => 12,
                'displayLog' => 'all',
                'itemsPerPage' => 10,
            ],
            '&qid_details=3',
            '/typo3/module/crawler/log?id=5&qid_details=3&setID=12&itemsPerPage=10&displayLog=${value}',
        ];
    }

    private function createUriBuilderExpectingCall(string $module, array $parameters, Uri $uri): UriBuilder
    {
        $uriBuilder = $this->createMock(UriBuilder::class);
        $uriBuilder->expects(self::once())
            ->method('buildUriFromRoute')
            ->with($module, $parameters)
            ->willReturn($uri);
        return $uriBuilder;
    }
}
