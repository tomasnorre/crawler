<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Sitemap;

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

use AOE\Crawler\Sitemap\SitemapPageResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(SitemapPageResolver::class)]
final class SitemapPageResolverTest extends FunctionalTestCase
{
    use SiteBasedTestTrait;

    /**
     * @noRector \Rector\DeadCode\Rector\ClassConst\RemoveUnusedClassConstantRector
     */
    protected const LANGUAGE_PRESETS = [
        'EN' => [
            'id' => 0,
            'title' => 'English',
            'locale' => 'en_US.UTF8',
        ],
        'DA' => [
            'id' => 1,
            'title' => 'Dansk',
            'locale' => 'da_DK.UTF8',
        ],
    ];

    protected array $coreExtensionsToLoad = ['info'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../data/pages.csv');
        $this->writeSiteConfiguration(
            'acme-com',
            $this->buildSiteConfiguration(1, 'https://acme.com/'),
            [
                $this->buildDefaultLanguageConfiguration('EN', '/'),
                $this->buildLanguageConfiguration('DA', '/da/', ['EN']),
            ]
        );
    }

    #[DataProvider('resolvePageIdDataProvider')]
    #[Test]
    public function resolvePageIdReturnsPageOfUrl(string $url, ?int $expected): void
    {
        self::assertSame($expected, $this->get(SitemapPageResolver::class)->resolvePageId($url));
    }

    public static function resolvePageIdDataProvider(): iterable
    {
        yield 'Root page' => ['https://acme.com/', 1];
        yield 'Subpage' => ['https://acme.com/archived', 2];
        yield 'Subpage in other language' => ['https://acme.com/da/archived', 2];
        yield 'Unknown page' => ['https://acme.com/unknown', null];
        yield 'Other host' => ['https://other.example.org/archived', null];
    }
}
