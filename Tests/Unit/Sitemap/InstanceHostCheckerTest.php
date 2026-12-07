<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Sitemap;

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

use AOE\Crawler\Sitemap\InstanceHostChecker;
use GuzzleHttp\Psr7\Uri;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(InstanceHostChecker::class)]
final class InstanceHostCheckerTest extends UnitTestCase
{
    use CreatesInstanceHostChecker;

    #[DataProvider('hostsOfSitesDataProvider')]
    #[Test]
    public function isInstanceHostAcceptsHostsOfSites(string $host): void
    {
        $siteLanguages = [
            new SiteLanguage(0, 'en_US.UTF-8', new Uri('https://en.example.com./'), []),
            new SiteLanguage(1, 'da_DK.UTF-8', new Uri('https://example.dk/'), []),
        ];
        // The raw configuration has the base variants that do not apply in this context, too
        $configuration = [
            'base' => 'https://example.com/',
            'baseVariants' => [
                [
                    'base' => 'https://example.ddev.site/',
                    'condition' => 'applicationContext == "Development"',
                ],
                [
                    'condition' => 'applicationContext == "Testing"',
                ],
                'no base variant',
                [
                    'base' => 'https://staging.example.com/',
                    'condition' => 'applicationContext == "Production/Staging"',
                ],
            ],
            'languages' => [
                [
                    'languageId' => 0,
                    'base' => '/',
                ],
                [
                    'languageId' => 1,
                    'base' => 'https://example.dk/',
                    'baseVariants' => [
                        [
                            'base' => 'example-dk.ddev.site/',
                            'condition' => 'applicationContext == "Development"',
                        ],
                    ],
                ],
                [
                    'languageId' => 2,
                    'base' => '/de/',
                    'baseVariants' => [
                        [
                            'base' => 'example.de/',
                            'condition' => 'applicationContext == "Development"',
                        ],
                    ],
                ],
                'no language',
            ],
        ];
        $site = $this->createStub(Site::class);
        // A fully qualified host name may end with a dot
        $site->method('getBase')->willReturn(new Uri('https://example.com./'));
        $site->method('getAllLanguages')->willReturn($siteLanguages);
        $site->method('getConfiguration')->willReturn($configuration);

        $checker = $this->createInstanceHostChecker(
            ['https://configuration.example.com', 'https://other-configuration.example.com'],
            [$site]
        );

        self::assertTrue($checker->isInstanceHost($host));
    }

    public static function hostsOfSitesDataProvider(): iterable
    {
        yield 'Site base' => ['example.com'];
        yield 'Base variant of site' => ['example.ddev.site'];
        yield 'Last base variant of site' => ['staging.example.com'];
        yield 'Language base' => ['en.example.com'];
        yield 'Other language base' => ['example.dk'];
        yield 'Base variant of language without scheme' => ['example-dk.ddev.site'];
        yield 'Base variant of language with path base' => ['example.de'];
        yield 'Upper case' => ['EXAMPLE.com'];
        yield 'Base URL of configuration' => ['configuration.example.com'];
        yield 'Base URL of other configuration' => ['other-configuration.example.com'];
        yield 'Trailing dot' => ['example.com.'];
    }

    #[DataProvider('baseUrlsDataProvider')]
    #[Test]
    public function isInstanceHostAcceptsHostsOfBaseUrlsOfConfigurations(string $baseUrl): void
    {
        self::assertTrue($this->createInstanceHostChecker([$baseUrl])->isInstanceHost('example.com'));
    }

    public static function baseUrlsDataProvider(): iterable
    {
        yield 'With scheme' => ['https://example.com'];
        yield 'With port and path' => ['http://Example.com:8080/en/'];
        yield 'Without scheme' => ['example.com'];
        yield 'Protocol relative' => ['//example.com'];
    }

    #[Test]
    public function isInstanceHostRejectsOtherHosts(): void
    {
        $checker = $this->createInstanceHostChecker(['https://example.com', '/', 'en/', 'example.com:abc/']);

        self::assertFalse($checker->isInstanceHost('other.example.org'));
        self::assertFalse($checker->isInstanceHost('www.example.com'));
        self::assertFalse($checker->isInstanceHost('com'));
        self::assertFalse($checker->isInstanceHost('en'));
        self::assertFalse($checker->isInstanceHost(''));
    }

    #[DataProvider('ipAddressesAndLocalhostDataProvider')]
    #[Test]
    public function isInstanceHostRejectsIpAddressesAndLocalhostEvenIfConfigured(string $host): void
    {
        $baseUrls = ['http://' . $host . ':8080', 'http://' . $host . '/'];
        self::assertFalse($this->createInstanceHostChecker($baseUrls)->isInstanceHost($host));
    }

    public static function ipAddressesAndLocalhostDataProvider(): iterable
    {
        yield 'IPv4' => ['127.0.0.1'];
        yield 'IPv4 with trailing dot' => ['127.0.0.1.'];
        yield 'Private IPv4' => ['192.168.1.10'];
        yield 'Short IPv4' => ['127.1'];
        yield 'IPv4 as number' => ['2130706433'];
        yield 'Hexadecimal IPv4' => ['0x7f.0.0.1'];
        yield 'Hexadecimal last label' => ['127.0.0.0X1'];
        yield 'Empty hexadecimal last label' => ['127.0.0.0x'];
        yield 'IPv6' => ['[::1]'];
        yield 'localhost' => ['localhost'];
        yield 'LOCALHOST' => ['LOCALHOST'];
        yield 'Subdomain of localhost' => ['crawler.localhost'];
    }

    #[DataProvider('hostsLikeIpAddressesDataProvider')]
    #[Test]
    public function isInstanceHostAcceptsHostsThatOnlyLookLikeIpAddresses(string $host): void
    {
        self::assertTrue($this->createInstanceHostChecker(['https://' . $host])->isInstanceHost($host));
    }

    public static function hostsLikeIpAddressesDataProvider(): iterable
    {
        yield 'Digits in last label' => ['example.com1'];
        yield 'Digits before last label' => ['127.0.0.1.example.com'];
        yield 'Hexadecimal like last label' => ['example.0xg'];
        yield 'localhost in name' => ['localhost.example.com'];
        yield 'Ending like localhost' => ['mylocalhost'];
    }
}
