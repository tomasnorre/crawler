<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Domain\Repository;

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

use AOE\Crawler\Domain\Repository\ConfigurationRepository;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

class ConfigurationRepositoryTest extends FunctionalTestCase
{
    private const PAGE_WITHOUT_CONFIGURATIONS = 11;

    protected array $coreExtensionsToLoad = ['info', 'seo'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    protected \AOE\Crawler\Domain\Repository\ConfigurationRepository $subject;

    /**
     * Creates the test environment.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new ConfigurationRepository(GeneralUtility::makeInstance(ConnectionPool::class));
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/tx_crawler_configuration.csv');
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/pages.csv');
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getCrawlerConfigurationRecordsFromRootLineReturnsEmptyArray(): void
    {
        self::assertEmpty(
            $this->subject->getCrawlerConfigurationRecordsFromRootLine(self::PAGE_WITHOUT_CONFIGURATIONS)
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getCrawlerConfigurationRecordsFromRootLineReturnsObjects(): void
    {
        $configurations = $this->subject->getCrawlerConfigurationRecordsFromRootLine(5);

        self::assertCount(4, $configurations);

        foreach ($configurations as $configuration) {
            self::assertContains((int) $configuration['uid'], [1, 5, 6, 8]);
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getCrawlerConfigurationRecordsFromRootLineUsesGivenParentIdsInsteadOfRootLine(): void
    {
        $configurations = $this->subject->getCrawlerConfigurationRecordsFromRootLine(
            self::PAGE_WITHOUT_CONFIGURATIONS,
            [5]
        );

        self::assertEqualsCanonicalizing([5, 6], array_map(intval(...), array_column($configurations, 'uid')));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function findBaseUrlsReturnsEachBaseUrlOfVisibleConfigurationsOnce(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(ConfigurationRepository::TABLE_NAME);
        $records = [
            [
                'name' => 'same base URL',
                'base_url' => 'https://www.example.com',
            ],
            [
                'name' => 'other base URL',
                'base_url' => 'https://example.org',
            ],
            [
                'name' => 'hidden',
                'base_url' => 'https://hidden.example.com',
                'hidden' => 1,
            ],
            [
                'name' => 'deleted',
                'base_url' => 'https://deleted.example.com',
                'deleted' => 1,
            ],
        ];
        foreach ($records as $record) {
            $connection->insert(ConfigurationRepository::TABLE_NAME, $record + [
                'pid' => 1,
                'configuration' => '',
                'exclude' => '',
            ]);
        }

        self::assertEqualsCanonicalizing(
            ['https://www.example.com', 'https://example.org'],
            $this->subject->findBaseUrls()
        );
    }
}
