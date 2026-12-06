<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Service;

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

use AOE\Crawler\Service\UrlService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class UrlServiceTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    /**
     * @noRector
     * @noRector \Rector\DeadCode\Rector\ClassConst\RemoveUnusedClassConstantRector
     */
    protected const LANGUAGE_PRESETS = [
        'EN' => [
            'id' => 0,
            'title' => 'English',
            'locale' => 'en_US.UTF8',
            'iso' => 'en',
            'hrefLang' => 'en-US',
            'direction' => '',
        ],
        'FR' => [
            'id' => 1,
            'title' => 'French',
            'locale' => 'fr_FR.UTF8',
            'iso' => 'fr',
            'hrefLang' => 'fr-FR',
            'direction' => '',
        ],
        'FR-CA' => [
            'id' => 2,
            'title' => 'Franco-Canadian',
            'locale' => 'fr_CA.UTF8',
            'iso' => 'fr',
            'hrefLang' => 'fr-CA',
            'direction' => '',
        ],
    ];

    protected array $coreExtensionsToLoad = ['info'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    protected UrlService $subject;

    /**
     * Creates the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->subject = GeneralUtility::makeInstance(UrlService::class);

        $this->importCSVDataSet(__DIR__ . '/../data/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../data/sys_template.csv');

        $this->writeSiteConfiguration(
            'acme-com',
            $this->buildSiteConfiguration(1, 'https://acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', 'https://acme.us/'),
                $this->buildLanguageConfiguration('FR', 'https://acme.fr/', ['EN']),
                $this->buildLanguageConfiguration('FR-CA', 'https://acme.ca/', ['FR', 'EN']),
            ]
        );
    }

    #[DataProvider('getUrlFromPageAndQueryParametersReturnExpectedUrlDataProvider')]
    #[Test]
    public function getUrlFromPageAndQueryParametersReturnExpectedUrl(
        int $pageId,
        string $queryString,
        string $alternativeBaseUrl,
        int $httpsOrHttp,
        Uri $expected
    ): void {
        $actual = $this->subject->getUrlFromPageAndQueryParameters(
            $pageId,
            $queryString,
            $alternativeBaseUrl,
            $httpsOrHttp
        );

        self::assertEquals($expected->getHost(), $actual->getHost());

        self::assertEquals($expected->getScheme(), $actual->getScheme());

        self::assertEquals($expected->getPath(), $actual->getPath());

        self::assertEquals($expected->getPort(), $actual->getPort());

        self::assertStringContainsString($expected->getQuery(), $actual->getQuery());

        self::assertEquals($expected->getUserInfo(), $actual->getUserInfo());
    }

    #[Test]
    public function getUrlFromPageAndQueryParametersReturnsNullIfPageIsNotAvailableInRequestedLanguage(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', [
            'uid' => 3,
            'pid' => 1,
            'title' => 'Hidden',
            'slug' => '/hidden',
            'hidden' => 1,
        ]);

        self::assertNull($this->subject->getUrlFromPageAndQueryParameters(3, 'L=1', '', 1));
    }

    #[DataProvider('getSitemapUrlDataProvider')]
    #[Test]
    public function getSitemapUrlReturnsUrlOfSitemap(
        int $pageId,
        string $sitemapUrl,
        ?string $alternativeBaseUrl,
        int $httpsOrHttp,
        ?string $expected
    ): void {
        $actual = $this->subject->getSitemapUrl($pageId, $sitemapUrl, $alternativeBaseUrl, $httpsOrHttp);

        self::assertSame($expected, $actual instanceof UriInterface ? (string) $actual : null);
    }

    public static function getSitemapUrlDataProvider(): iterable
    {
        yield 'Default sitemap of the site' => [1, '', null, 0, 'https://acme.us/sitemap.xml'];
        yield 'Default sitemap of the site of a subpage' => [2, '', null, 0, 'https://acme.us/sitemap.xml'];
        yield 'Path' => [1, '/sitemap-type/news/sitemap.xml', null, 0, 'https://acme.us/sitemap-type/news/sitemap.xml'];
        yield 'Absolute URL' => [1, 'http://example.org/map.xml', null, 1, 'http://example.org/map.xml'];
        yield 'Base URL' => [1, '', 'http://acme.local:8080/', 0, 'http://acme.local:8080/sitemap.xml'];
        yield 'Forced http' => [1, 'sitemap.xml?page=2', null, -1, 'http://acme.us/sitemap.xml?page=2'];
        yield 'Page without site has no host' => [1234, '', null, 0, null];
    }

    public static function getUrlFromPageAndQueryParametersReturnExpectedUrlDataProvider(): iterable
    {
        $uri = new Uri();

        /* Todo: Look into why we added these tests cases, doesn't look like they make sense any more.
       yield 'Site is not instance of Site::class + http' => [
           'pageId' => 1234,
           'queryString' => '?id=1234&param=foo',
           'alternativeBaseUrl' => 'http://www.example.com',
           'httpsOrHttp' => -1,
           'expected' =>
               $uri->withScheme('http')
                   ->withHost('www.example.com')
                   ->withPath('/pageuid-1234')
                   ->withQuery('param=foo'),
       ];
      yield 'Site is not instance of Site::class + https' => [
           'pageId' => 1234,
           'queryString' => '?id=1234&param=foo',
           'alternativeBaseUrl' => 'https://www.example.com',
           'httpsOrHttp' => 1,
           'expected' =>
               $uri->withScheme('https')
                   ->withHost('www.example.com')
                   ->withPath('/pageuid-1234')
                   ->withQuery('param=foo'),
       ];
       yield 'Site is not instance of Site::class + https + userinfo' => [
           'pageId' => 1234,
           'queryString' => '?id=1234&param=foo',
           'alternativeBaseUrl' => 'https://username:password@www.example.com',
           'httpsOrHttp' => 1,
           'expected' =>
               $uri->withScheme('https')
                   ->withHost('www.example.com')
                   ->withPath('/pageuid-1234')
                   ->withQuery('param=foo')
                   ->withUserInfo('username', 'password'),
       ];
        */
        yield 'Only with pageId' => [
            'pageId' => 1,
            'queryString' => '',
            'alternativeBaseUrl' => '',
            'httpsOrHttp' => 1,
            'expected' => $uri->withScheme('https')
                ->withHost('acme.us')
                ->withPath('/'),
        ];
        yield 'With PageId and QueryString' => [
            'pageId' => 1,
            'queryString' => 'id=21&q=crawler',
            'alternativeBaseUrl' => '',
            'httpsOrHttp' => 1,
            'expected' => $uri->withScheme('https')
                ->withHost('acme.us')
                ->withPath('/')
                ->withQuery('q=crawler'),
        ];
        yield 'With PageId and QueryString (including Language (FR))' => [
            'pageId' => 1,
            'queryString' => 'id=21&L=1&q=crawler',
            'alternativeBaseUrl' => '',
            'httpsOrHttp' => 1,
            'expected' => $uri->withScheme('https')
                ->withHost('acme.fr')
                ->withPath('/')
                ->withQuery('q=crawler'),
        ];
        yield 'With alternative BaseUrl' => [
            'pageId' => 1,
            'queryString' => '',
            'alternativeBaseUrl' => 'https://www.acme.co.uk',
            'httpsOrHttp' => 1,
            'expected' => $uri->withScheme('https')
                ->withHost('www.acme.co.uk')
                ->withPath('/'),
        ];
        yield 'With alternative BaseUrl and port' => [
            'pageId' => 1,
            'queryString' => '',
            'alternativeBaseUrl' => 'https://www.acme.co.uk:443',
            'httpsOrHttp' => 1,
            'expected' => $uri->withScheme('https')
                ->withHost('www.acme.co.uk')
                ->withPath('/')
                ->withPort(443),
        ];
    }
}
