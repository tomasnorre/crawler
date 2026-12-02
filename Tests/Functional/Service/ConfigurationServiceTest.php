<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Service;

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
use AOE\Crawler\Domain\Repository\ConfigurationRepository;
use AOE\Crawler\Service\ConfigurationService;
use AOE\Crawler\Service\ExcludeStringExpander;
use AOE\Crawler\Service\ParameterExpander;
use AOE\Crawler\Service\QueryStringCombiner;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Authentication\GroupResolver;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\TypoScript\TypoScriptStringFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class ConfigurationServiceTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = ['info', 'seo'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    #[Test]
    public function addConfigurationsFromDatabaseReturnsArray(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = [
            'maxCompileUrls' => 100,
        ];

        $queryStringCombiner = new QueryStringCombiner();
        $configurationRepository = new ConfigurationRepository(GeneralUtility::makeInstance(ConnectionPool::class));
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tx_crawler_configuration.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');

        $configurationService = new ConfigurationService(
            $queryStringCombiner,
            $configurationRepository,
            GeneralUtility::makeInstance(GroupResolver::class),
            $this->get(ParameterExpander::class),
            new ExcludeStringExpander(),
            $this->get(ExtensionConfigurationProvider::class),
            $this->get(TypoScriptStringFactory::class),
        );

        $configurations = $configurationService->addConfigurationsFromDatabase(1, []);

        self::assertArrayHasKey('default', $configurations);
        self::assertArrayHasKey('Not hidden or deleted', $configurations);
    }

    #[Test]
    public function addConfigurationsFromDatabaseUsesSitemapRecordOnlyOnItsPage(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages.csv');
        $this->getConnectionPool()->getConnectionForTable('tx_crawler_configuration')->insert(
            'tx_crawler_configuration',
            [
                'pid' => 1,
                'name' => 'sitemap',
                'sitemap' => 1,
                'sitemap_url' => '/sitemap-type/news/sitemap.xml',
                'configuration' => '',
                'base_url' => '',
                'exclude' => '',
            ]
        );
        $configurationService = $this->get(ConfigurationService::class);

        $configurations = $configurationService->addConfigurationsFromDatabase(1, []);

        self::assertSame('/sitemap-type/news/sitemap.xml', $configurations['sitemap']->getSitemapUrl());
        self::assertSame([], $configurationService->addConfigurationsFromDatabase(3, []));
    }
}
