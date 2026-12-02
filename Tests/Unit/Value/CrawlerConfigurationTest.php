<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Value;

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

use AOE\Crawler\Value\CrawlerConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(CrawlerConfiguration::class)]
final class CrawlerConfigurationTest extends UnitTestCase
{
    #[Test]
    public function gettersReturnTheSettings(): void
    {
        $configuration = new CrawlerConfiguration([
            'key' => 'news',
            'procInstrFilter' => 'tx_indexedsearch_reindex',
            'procInstrParams.' => [
                'mode' => 'full',
            ],
            'baseUrl' => 'https://example.com/',
            'force_ssl' => '-1',
            'userGroups' => '1,2',
            'exclude' => '5+2',
        ]);

        self::assertSame('news', $configuration->getName());
        self::assertSame('tx_indexedsearch_reindex', $configuration->getProcessingInstructionFilter());
        self::assertSame([
            'mode' => 'full',
        ], $configuration->getProcessingInstructionParameters());
        self::assertSame('https://example.com/', $configuration->getBaseUrl());
        self::assertSame(-1, $configuration->getForceSsl());
        self::assertSame('1,2', $configuration->getUserGroups());
        self::assertSame('5+2', $configuration->getExclude());
    }

    #[Test]
    public function gettersReturnDefaultsForMissingSettings(): void
    {
        $configuration = new CrawlerConfiguration([]);

        self::assertSame('', $configuration->getName());
        self::assertSame('', $configuration->getProcessingInstructionFilter());
        self::assertNull($configuration->getProcessingInstructionParameters());
        self::assertNull($configuration->getBaseUrl());
        self::assertSame(0, $configuration->getForceSsl());
        self::assertSame('', $configuration->getUserGroups());
        self::assertSame('', $configuration->getExclude());
        self::assertNull($configuration->getSitemapUrl());
    }

    #[Test]
    public function sitemapUrlIsReturnedForSitemapConfigurations(): void
    {
        self::assertSame('', (new CrawlerConfiguration([
            'sitemapUrl' => '',
        ]))->getSitemapUrl());
        self::assertSame('/news.xml', (new CrawlerConfiguration([
            'sitemapUrl' => '/news.xml',
        ]))->getSitemapUrl());
        self::assertNull((new CrawlerConfiguration([
            'sitemapUrl' => 1,
        ]))->getSitemapUrl());
    }

    #[Test]
    public function emptyBaseUrlIsNoBaseUrl(): void
    {
        $configuration = new CrawlerConfiguration([
            'baseUrl' => '',
        ]);

        self::assertNull($configuration->getBaseUrl());
    }

    #[Test]
    public function processingInstructionParametersThatAreNoArrayAreNoParameters(): void
    {
        $configuration = new CrawlerConfiguration([
            'procInstrParams.' => 'mode = full',
        ]);

        self::assertNull($configuration->getProcessingInstructionParameters());
    }

    #[Test]
    public function hashIsBuiltLikeTheHashesAlreadyInTheQueue(): void
    {
        $settings = [
            'key' => 'default',
            'procInstrFilter' => 'tx_indexedsearch_reindex',
        ];
        $parameters = [
            'L' => '[0|1]',
        ];
        $configuration = new CrawlerConfiguration(settings: $settings, parameters: $parameters, origin: 'pagets');

        self::assertSame(
            md5(serialize([
                'subCfg' => $settings,
                'paramParsed' => $parameters,
                'origin' => 'pagets',
            ])),
            $configuration->getHash()
        );
    }

    #[Test]
    public function hashIgnoresTheExpandedParametersAndQueryStrings(): void
    {
        $settings = [
            'key' => 'default',
        ];
        $configuration = new CrawlerConfiguration($settings);
        $configurationWithUrls = new CrawlerConfiguration(
            settings: $settings,
            expandedParameters: [
                'L' => [0, 1],
            ],
            queryStrings: ['?id=5&L=0', '?id=5&L=1'],
        );

        self::assertSame($configuration->getHash(), $configurationWithUrls->getHash());
    }

    #[Test]
    public function toArrayReturnsTheArrayOfTheProcessUrlsHook(): void
    {
        $configuration = new CrawlerConfiguration(
            settings: [
                'key' => 'default',
            ],
            parameters: [
                'L' => '[0|1]',
            ],
            expandedParameters: [
                'L' => [0, 1],
            ],
            queryStrings: ['?id=5&L=0', '?id=5&L=1'],
            origin: 'tx_crawler_configuration_3',
        );

        self::assertSame([
            'subCfg' => [
                'key' => 'default',
            ],
            'paramParsed' => [
                'L' => '[0|1]',
            ],
            'paramExpanded' => [
                'L' => [0, 1],
            ],
            'origin' => 'tx_crawler_configuration_3',
            'URLs' => ['?id=5&L=0', '?id=5&L=1'],
        ], $configuration->toArray());
    }

    #[Test]
    public function fromArrayCreatesTheConfigurationFromTheArrayOfTheProcessUrlsHook(): void
    {
        $configuration = CrawlerConfiguration::fromArray([
            'subCfg' => [
                'key' => 'default',
            ],
            'paramParsed' => [
                'L' => '[0|1]',
            ],
            'paramExpanded' => [
                'L' => [0, 1],
            ],
            'origin' => 'pagets',
            'URLs' => ['?id=5&L=0', '?id=5&L=1'],
        ]);

        self::assertSame('default', $configuration->getName());
        self::assertSame([
            'L' => '[0|1]',
        ], $configuration->parameters);
        self::assertSame([
            'L' => [0, 1],
        ], $configuration->expandedParameters);
        self::assertSame('pagets', $configuration->origin);
        self::assertSame(['?id=5&L=0', '?id=5&L=1'], $configuration->queryStrings);
    }

    #[Test]
    public function fromArraySkipsInvalidValues(): void
    {
        $configuration = CrawlerConfiguration::fromArray([
            'subCfg' => 'no array',
            'paramExpanded' => [
                'L' => [0, 1],
                'S' => 'no array',
            ],
            'origin' => ['no string'],
            'URLs' => ['?id=5', ['no string']],
        ]);

        self::assertSame('', $configuration->getName());
        self::assertSame([], $configuration->parameters);
        self::assertSame([
            'L' => [0, 1],
        ], $configuration->expandedParameters);
        self::assertSame('', $configuration->origin);
        self::assertSame(['?id=5'], $configuration->queryStrings);
    }
}
