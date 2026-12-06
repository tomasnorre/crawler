<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Service;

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

use AOE\Crawler\Configuration\ExtensionConfigurationProvider;
use AOE\Crawler\Domain\Repository\ConfigurationRepository;
use AOE\Crawler\Service\ConfigurationService;
use AOE\Crawler\Service\ExcludeStringExpander;
use AOE\Crawler\Service\ParameterExpander;
use AOE\Crawler\Service\UrlService;
use Psr\Container\ContainerInterface;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Authentication\GroupResolver;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\TypoScript\Tokenizer\LosslessTokenizer;
use TYPO3\CMS\Core\TypoScript\TypoScriptStringFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[\PHPUnit\Framework\Attributes\CoversClass(\AOE\Crawler\Service\ConfigurationService::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\AOE\Crawler\Service\ParameterExpander::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\AOE\Crawler\Service\UrlService::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\AOE\Crawler\Configuration\ExtensionConfigurationProvider::class)]
class ConfigurationServiceTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    #[\PHPUnit\Framework\Attributes\DataProvider('removeDisallowedConfigurationsDataProvider')]
    #[\PHPUnit\Framework\Attributes\Test]
    public function removeDisallowedConfigurationsReturnsExpectedArray(
        array $allowed,
        array $configuration,
        array $expected
    ): void {
        self::assertEquals(
            $expected,
            ConfigurationService::removeDisallowedConfigurations($allowed, $configuration)
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('backendGroupAccessDataProvider')]
    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromDatabaseRespectsBackendGroupsOfNonAdminUser(
        string $beGroups,
        bool $expectedToBeProcessed
    ): void {
        $backendUser = $this->createStub(BackendUserAuthentication::class);
        $backendUser->method('isAdmin')->willReturn(false);
        $backendUser->user = [
            'uid' => 1,
            'usergroup' => '3',
        ];
        $GLOBALS['BE_USER'] = $backendUser;
        $groupResolver = $this->createMock(GroupResolver::class);
        $groupResolver->expects(self::once())->method('resolveGroupsForUser')
            ->with($backendUser->user, 'be_groups')
            ->willReturn([
                [
                    'uid' => 4,
                    'title' => 'Subgroup',
                ],
                [
                    'uid' => 3,
                    'title' => 'Editors',
                ],
            ]);
        $configurationRepository = $this->createStub(ConfigurationRepository::class);
        $configurationRepository->method('getCrawlerConfigurationRecordsFromRootLine')->willReturn([
            [
                'uid' => 7,
                'name' => 'default',
                'begroups' => $beGroups,
                'pidsonly' => '',
                'exclude' => '',
                'configuration' => '&L=1',
                'processing_instruction_parameters_ts' => '',
                'processing_instruction_filter' => '',
                'base_url' => '',
                'force_ssl' => '0',
                'fegroups' => '',
            ],
        ]);
        if ($expectedToBeProcessed) {
            GeneralUtility::addInstance(
                TypoScriptStringFactory::class,
                new TypoScriptStringFactory($this->createStub(ContainerInterface::class), new LosslessTokenizer())
            );
        }
        $urlService = $this->createStub(UrlService::class);
        $urlService->method('compileUrls')->willReturn([]);
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = [];
        $subject = new ConfigurationService(
            $urlService,
            $configurationRepository,
            $groupResolver,
            new ParameterExpander(),
            new ExcludeStringExpander(),
            $this->createExtensionConfigurationProvider(),
        );

        $result = $subject->getConfigurationFromDatabase(5, []);

        self::assertSame($expectedToBeProcessed, isset($result['default']));
    }

    public static function backendGroupAccessDataProvider(): iterable
    {
        yield 'Group of the user' => ['3', true];
        yield 'Subgroup of the user' => ['5,4', true];
        yield 'Other group' => ['5', false];
    }

    public static function removeDisallowedConfigurationsDataProvider(): iterable
    {
        yield 'both allowed and configuration is empty' => [
            'allowed' => [],
            'configuration' => [],
            'expected' => [],
        ];
        yield 'allowed is empty' => [
            'allowed' => [],
            'configuration' => [
                'default' => 'configuration-text',
                'news' => 'configuration-text',
            ],
            'expected' => [
                'default' => 'configuration-text',
                'news' => 'configuration-text',
            ],
        ];
        yield 'all configurations are allowed' => [
            'allowed' => ['default', 'news'],
            'configuration' => [
                'default' => 'configuration-text',
                'news' => 'configuration-text',
            ],
            'expected' => [
                'default' => 'configuration-text',
                'news' => 'configuration-text',
            ],
        ];
        yield 'news is not allowed' => [
            'allowed' => ['default'],
            'configuration' => [
                'default' => 'configuration-text',
                'news' => 'configuration-text',
            ],
            'expected' => [
                'default' => 'configuration-text',
            ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('getConfigurationFromPageTSDataProvider')]
    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromPageTS(
        array $pageTSConfig,
        int $pageId,
        string $mountPoint,
        array $compiledUrls,
        array $expected
    ): void {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = [];

        $urlService = $this->createStub(UrlService::class);
        $urlService->method('compileUrls')->willReturn($compiledUrls);
        $configurationService = GeneralUtility::makeInstance(
            ConfigurationService::class,
            $urlService,
            $this->createStub(ConfigurationRepository::class),
            $this->createStub(GroupResolver::class),
            new ParameterExpander(),
            new ExcludeStringExpander(),
            $this->createExtensionConfigurationProvider(),
        );

        self::assertEquals(
            $expected,
            $configurationService->getConfigurationFromPageTS($pageTSConfig, $pageId, [], $mountPoint)
        );
    }

    public static function getConfigurationFromPageTSDataProvider(): iterable
    {
        yield 'Empty Array' => [
            'pageTSConfig' => [],
            'pageId' => 1,
            'mountPoint' => '',
            'compiledUrls' => [],
            'expected' => [],
        ];
        yield 'PageTSConfig with empty mountPoint returning no URLs' => [
            'pageTSConfig' => [
                'tx_crawler.' => [
                    'crawlerCfg.' => [
                        'paramSets.' => [
                            'myConfigurationKeyName' => '&tx_myext[items]=[_TABLE:tt_myext_items;_PID:15;_WHERE: hidden = 0]',
                            'myConfigurationKeyName.' => [
                                'pidsOnly' => '1',
                                'procInstrFilter' => 'tx_indexedsearch_reindex',
                            ],
                        ],
                    ],
                ],
            ],
            'pageId' => 1,
            'mountPoint' => '',
            'compiledUrls' => [],
            'expected' => [
                'myConfigurationKeyName' => [
                    'subCfg' => [
                        'pidsOnly' => '1',
                        'procInstrFilter' => 'tx_indexedsearch_reindex',
                        'key' => 'myConfigurationKeyName',
                    ],
                    'paramParsed' => [
                        'tx_myext[items]' => '[_TABLE:tt_myext_items;_PID:15;_WHERE: hidden = 0]',
                    ],
                    'paramExpanded' => [
                        'tx_myext[items]' => [],
                    ],
                    'origin' => 'pagets',
                    'URLs' => [],
                ],
            ],
        ];
        yield '_TABLE not at first position, returning the parts' => [
            'pageTSConfig' => [
                'tx_crawler.' => [
                    'crawlerCfg.' => [
                        'paramSets.' => [
                            'myConfigurationKeyName' => '&tx_myext[items]=[_FIELD:custom;_TABLE:tt_myext_items;_PID:15;_WHERE: hidden = 0]',
                            'myConfigurationKeyName.' => [
                                'pidsOnly' => '1',
                                'procInstrFilter' => 'tx_indexedsearch_reindex',
                            ],
                        ],
                    ],
                ],
            ],
            'pageId' => 1,
            'mountPoint' => '',
            'compiledUrls' => [],
            'expected' => [
                'myConfigurationKeyName' => [
                    'subCfg' => [
                        'pidsOnly' => '1',
                        'procInstrFilter' => 'tx_indexedsearch_reindex',
                        'key' => 'myConfigurationKeyName',
                    ],
                    'paramParsed' => [
                        'tx_myext[items]' => '[_FIELD:custom;_TABLE:tt_myext_items;_PID:15;_WHERE: hidden = 0]',
                    ],
                    'paramExpanded' => [
                        'tx_myext[items]' => ['_FIELD:custom;_TABLE:tt_myext_items;_PID:15;_WHERE: hidden = 0'],
                    ],
                    'origin' => 'pagets',
                    'URLs' => [],
                ],
            ],
        ];
        yield 'PageTSConfig with empty mountPoint returning URLs' => [
            'pageTSConfig' => [
                'tx_crawler.' => [
                    'crawlerCfg.' => [
                        'paramSets.' => [
                            'myConfigurationKeyName' => '&S=CRAWL&L=[0-1]',
                            'myConfigurationKeyName.' => [
                                'pidsOnly' => '1',
                                'procInstrFilter' => 'tx_indexedsearch_reindex',
                            ],
                        ],
                    ],
                ],
            ],
            'pageId' => 1,
            'mountPoint' => '',
            'compiledUrls' => ['?id=1&L=0&S=CRAWL', '?id=1&L=1&S=CRAWL'],
            'expected' => [
                'myConfigurationKeyName' => [
                    'subCfg' => [
                        'pidsOnly' => '1',
                        'procInstrFilter' => 'tx_indexedsearch_reindex',
                        'key' => 'myConfigurationKeyName',
                    ],
                    'paramParsed' => [
                        'S' => 'CRAWL',
                        'L' => '[0-1]',
                    ],
                    'paramExpanded' => [
                        'S' => ['CRAWL'],
                        'L' => [0, 1],
                    ],
                    'origin' => 'pagets',
                    'URLs' => ['?id=1&L=0&S=CRAWL', '?id=1&L=1&S=CRAWL'],
                ],
            ],
        ];
        yield 'PageTSConfig with empty mountPoint returning URLs, switching range parameters around' => [
            'pageTSConfig' => [
                'tx_crawler.' => [
                    'crawlerCfg.' => [
                        'paramSets.' => [
                            'myConfigurationKeyName' => '&S=CRAWL&L=[0-1]&RANGE=[10-6]',
                            'myConfigurationKeyName.' => [
                                'pidsOnly' => '1',
                                'procInstrFilter' => 'tx_indexedsearch_reindex',
                            ],
                        ],
                    ],
                ],
            ],
            'pageId' => 1,
            'mountPoint' => '',
            'compiledUrls' => ['?id=1&L=0&S=CRAWL', '?id=1&L=1&S=CRAWL'],
            'expected' => [
                'myConfigurationKeyName' => [
                    'subCfg' => [
                        'pidsOnly' => '1',
                        'procInstrFilter' => 'tx_indexedsearch_reindex',
                        'key' => 'myConfigurationKeyName',
                    ],
                    'paramParsed' => [
                        'S' => 'CRAWL',
                        'L' => '[0-1]',
                        'RANGE' => '[10-6]',
                    ],
                    'paramExpanded' => [
                        'S' => ['CRAWL'],
                        'L' => [0, 1],
                        'RANGE' => [6, 7, 8, 9, 10],
                    ],
                    'origin' => 'pagets',
                    'URLs' => ['?id=1&L=0&S=CRAWL', '?id=1&L=1&S=CRAWL'],
                ],
            ],
        ];
        yield 'PageTSConfig with mountPoint given' => [
            'pageTSConfig' => [
                'tx_crawler.' => [
                    'crawlerCfg.' => [
                        'paramSets.' => [
                            'myConfigurationKeyName' => '&S=CRAWL&L=[0-1]',
                            'myConfigurationKeyName.' => [
                                'pidsOnly' => '1',
                                'procInstrFilter' => 'tx_indexedsearch_reindex',
                            ],
                        ],
                    ],
                ],
            ],
            'pageId' => 1,
            'mountPoint' => 'mpstring',
            'compiledUrls' => ['?id=1&MP=mpstring&L=0&S=CRAWL', '?id=1&MP=mpstring&L=1&S=CRAWL'],
            'expected' => [
                'myConfigurationKeyName' => [
                    'subCfg' => [
                        'pidsOnly' => '1',
                        'procInstrFilter' => 'tx_indexedsearch_reindex',
                        'key' => 'myConfigurationKeyName',
                    ],
                    'paramParsed' => [
                        'S' => 'CRAWL',
                        'L' => '[0-1]',
                    ],
                    'paramExpanded' => [
                        'S' => ['CRAWL'],
                        'L' => [0, 1],
                    ],
                    'origin' => 'pagets',
                    'URLs' => ['?id=1&MP=mpstring&L=0&S=CRAWL', '?id=1&MP=mpstring&L=1&S=CRAWL'],
                ],
            ],
        ];

        yield 'PageTSConfig with mountPoint given, but with params that needs trimming' => [
            'pageTSConfig' => [
                'tx_crawler.' => [
                    'crawlerCfg.' => [
                        'paramSets.' => [
                            'myConfigurationKeyName' => '&S=CRAWL&L=[0-1]',
                            'myConfigurationKeyName.' => [
                                'pidsOnly' => '1',
                                'procInstrFilter' => ' tx_indexedsearch_reindex ',
                            ],
                        ],
                    ],
                ],
            ],
            'pageId' => 1,
            'mountPoint' => 'mpstring',
            'compiledUrls' => ['?id=1&MP=mpstring&L=0&S=CRAWL', '?id=1&MP=mpstring&L=1&S=CRAWL'],
            'expected' => [
                'myConfigurationKeyName' => [
                    'subCfg' => [
                        'pidsOnly' => '1',
                        'procInstrFilter' => 'tx_indexedsearch_reindex',
                        'key' => 'myConfigurationKeyName',
                    ],
                    'paramParsed' => [
                        'S' => 'CRAWL',
                        'L' => '[0-1]',
                    ],
                    'paramExpanded' => [
                        'S' => ['CRAWL'],
                        'L' => [0, 1],
                    ],
                    'origin' => 'pagets',
                    'URLs' => ['?id=1&MP=mpstring&L=0&S=CRAWL', '?id=1&MP=mpstring&L=1&S=CRAWL'],
                ],
            ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('compileUrlsArgumentsDataProvider')]
    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromPageTSCompilesUrlsOfPage(
        array $extensionSettings,
        string $mountPoint,
        string $expectedUrl,
        int $expectedMaxUrls
    ): void {
        $urlService = $this->createMock(UrlService::class);
        $urlService->expects(self::once())->method('compileUrls')
            ->with([
                'L' => ['1'],
            ], [$expectedUrl], $expectedMaxUrls)
            ->willReturn(['compiled']);

        $result = $this->getConfigurationService($urlService, $extensionSettings)->getConfigurationFromPageTS(
            $this->getPageTsConfig([
                'default' => '&L=1',
            ]),
            5,
            [],
            $mountPoint
        );

        self::assertSame(['compiled'], $result['default']['URLs']);
    }

    public static function compileUrlsArgumentsDataProvider(): iterable
    {
        yield 'Default maximum of URLs' => [[], '', '?id=5', 10_000];
        yield 'Mount point' => [[], '3-4', '?id=5&MP=3-4', 10_000];
        yield 'Configured maximum of URLs' => [[
            'maxCompileUrls' => '5',
        ], '', '?id=5', 5];
        yield 'Lowest maximum of URLs' => [[
            'maxCompileUrls' => '1',
        ], '', '?id=5', 1];
        yield 'No maximum of URLs' => [[
            'maxCompileUrls' => '0',
        ], '', '?id=5', 10_000];
        yield 'Maximum of URLs below range' => [[
            'maxCompileUrls' => '-5',
        ], '', '?id=5', 1];
        yield 'Highest maximum of URLs' => [[
            'maxCompileUrls' => '1000000000',
        ], '', '?id=5', 1_000_000_000];
        yield 'Maximum of URLs above range' => [[
            'maxCompileUrls' => '1000000001',
        ], '', '?id=5', 1_000_000_000];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('pidsOnlyDataProvider')]
    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromPageTSRespectsPidsOnly(string $pidsOnly, bool $expectedToBeProcessed): void
    {
        $pageTsConfig = $this->getPageTsConfig([
            'default' => '&L=1',
        ], [
            'default' => [
                'pidsOnly' => $pidsOnly,
            ],
        ]);

        $result = $this->getConfigurationService()->getConfigurationFromPageTS($pageTsConfig, 5, []);

        self::assertSame($expectedToBeProcessed, isset($result['default']));
    }

    public static function pidsOnlyDataProvider(): iterable
    {
        yield 'No pidsOnly' => ['', true];
        yield 'Page is listed' => ['5', true];
        yield 'Page is listed with spaces' => [' 3 , 5 ', true];
        yield 'Page is not listed' => ['3,4', false];
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromPageTSIgnoresParamSetsWithoutConfiguration(): void
    {
        $pageTsConfig = [
            'tx_crawler.' => [
                'crawlerCfg.' => [
                    'paramSets.' => [
                        'default' => '&L=1',
                    ],
                ],
            ],
        ];

        self::assertSame([], $this->getConfigurationService()->getConfigurationFromPageTS($pageTsConfig, 5, []));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromPageTSReturnsAllParamSets(): void
    {
        $result = $this->getConfigurationService()->getConfigurationFromPageTS(
            $this->getPageTsConfig([
                'default' => '&L=1',
                'news' => '&L=2',
            ]),
            5,
            []
        );

        self::assertSame(['default', 'news'], array_keys($result));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('expandParametersDataProvider')]
    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromPageTSExpandsParameters(string $paramSet, array $expected): void
    {
        $result = $this->getConfigurationService()->getConfigurationFromPageTS(
            $this->getPageTsConfig([
                'default' => $paramSet,
            ]),
            5,
            []
        );

        self::assertSame($expected, $result['default']['paramExpanded']);
    }

    public static function expandParametersDataProvider(): iterable
    {
        yield 'Literal value' => [
            '&L=1', [
                'L' => ['1'],
            ]];
        yield 'Values wrapped in spaces' => [
            '&L= [a|b] ', [
                'L' => ['a', 'b'],
            ]];
        yield 'Missing closing bracket' => [
            '&L=[a|b', [
                'L' => ['[a|b'],
            ]];
        yield 'Missing opening bracket' => [
            '&L=a|b]', [
                'L' => ['a|b]'],
            ]];
        // The first value is the matched string, the following are incremented integers
        yield 'Range' => [
            '&L=[1 - 3]', [
                'L' => ['1', 2, 3],
            ]];
        yield 'Range with spaces' => [
            '&L=[ 1-2 |x]', [
                'L' => ['1', 2, 'x'],
            ]];
        yield 'Text before range' => [
            '&L=[a1-3]', [
                'L' => ['a1-3'],
            ]];
        yield 'Text after range' => [
            '&L=[1-3a]', [
                'L' => ['1-3a'],
            ]];
        yield 'Duplicate values' => [
            '&L=[a|a|b]', [
                'L' => [
                    0 => 'a',
                    2 => 'b',
                ],
            ]];
        yield 'Table with spaces and unknown table' => [
            '&L=[ _TABLE:tx_unknown_table]', [
                'L' => [],
            ]];
        yield 'Parameters are sorted' => [
            '&b=[1]&a=[2]', [
                'a' => ['2'],
                'b' => ['1'],
            ]];
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromPageTSLimitsRangesToThousandValues(): void
    {
        $result = $this->getConfigurationService()->getConfigurationFromPageTS(
            $this->getPageTsConfig([
                'default' => '&L=[1-1005]',
            ]),
            5,
            []
        );

        self::assertSame(['1', ...range(2, 1000)], $result['default']['paramExpanded']['L']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromPageTSContinuesWithNextParamSetIfPageIsNotInPidsOnly(): void
    {
        $pageTsConfig = $this->getPageTsConfig([
            'first' => '&L=1',
            'second' => '&L=2',
            'third' => '&L=3',
        ], [
            'first' => [
                'pidsOnly' => 5,
            ],
            'second' => [
                'pidsOnly' => 6,
            ],
        ]);

        $result = $this->getConfigurationService()->getConfigurationFromPageTS($pageTsConfig, 5, []);

        self::assertSame(['first', 'third'], array_keys($result));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromDatabaseBuildsConfigurationFromRecord(): void
    {
        $urlService = $this->createMock(UrlService::class);
        $urlService->expects(self::once())->method('compileUrls')
            ->with([
                'L' => ['1'],
                'tx_news' => ['2', 3],
            ], ['?id=5'], 10_000)
            ->willReturn(['?id=5&L=1']);
        $result = $this->getConfigurationService(
            $urlService,
            configurationRepository: $this->getConfigurationRepository(5, [
                $this->getConfigurationRecord([
                    'processing_instruction_parameters_ts' => "foo = bar\nbaz.qux = 1",
                    'processing_instruction_filter' => 'tx_indexedsearch_reindex',
                    'base_url' => 'https://example.com/',
                    'force_ssl' => '1',
                    'fegroups' => '1,2',
                    'exclude' => '6',
                    'configuration' => '&L=1&tx_news=[2-3]',
                ]),
            ])
        )->getConfigurationFromDatabase(5, []);

        self::assertSame([
            'default' => [
                'subCfg' => [
                    'procInstrFilter' => 'tx_indexedsearch_reindex',
                    'procInstrParams.' => [
                        'foo' => 'bar',
                        'baz.' => [
                            'qux' => '1',
                        ],
                    ],
                    'baseUrl' => 'https://example.com/',
                    'force_ssl' => 1,
                    'userGroups' => '1,2',
                    'exclude' => '6',
                    'key' => 'default',
                ],
                'paramParsed' => [
                    'L' => '1',
                    'tx_news' => '[2-3]',
                ],
                'paramExpanded' => [
                    'L' => ['1'],
                    'tx_news' => ['2', 3],
                ],
                'origin' => 'tx_crawler_configuration_7',
                'URLs' => ['?id=5&L=1'],
            ],
        ], $result);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromDatabaseKeepsPreviouslyDefinedConfigurations(): void
    {
        $result = $this->getConfigurationService(
            configurationRepository: $this->getConfigurationRepository(5, [
                $this->getConfigurationRecord([
                    'name' => 'default',
                ]),
                $this->getConfigurationRecord([
                    'name' => 'news',
                    'uid' => 8,
                ]),
            ])
        )->getConfigurationFromDatabase(5, [
            'default' => 'from page TSconfig',
        ]);

        self::assertSame(['default', 'news'], array_keys($result));
        self::assertSame('from page TSconfig', $result['default']);
        self::assertSame('tx_crawler_configuration_8', $result['news']['origin']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('getConfigurationFromDatabaseRespectsPidsOnlyAndExcludeDataProvider')]
    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromDatabaseRespectsPidsOnlyAndExclude(
        array $record,
        bool $expectedToBeProcessed
    ): void {
        $result = $this->getConfigurationService(
            configurationRepository: $this->getConfigurationRepository(5, [
                $this->getConfigurationRecord($record),
                $this->getConfigurationRecord([
                    'name' => 'last',
                ]),
            ], $expectedToBeProcessed ? 2 : 1)
        )->getConfigurationFromDatabase(5, []);

        self::assertSame($expectedToBeProcessed, isset($result['default']));
        self::assertArrayHasKey('last', $result);
    }

    public static function getConfigurationFromDatabaseRespectsPidsOnlyAndExcludeDataProvider(): iterable
    {
        yield 'Page is in pidsonly' => [[
            'pidsonly' => '3, 5',
        ], true];
        yield 'Page is in pidsonly given as integer' => [[
            'pidsonly' => 5,
        ], true];
        yield 'Page is not in pidsonly' => [[
            'pidsonly' => '3,4',
        ], false];
        yield 'Page is excluded' => [[
            'exclude' => '4,5',
        ], false];
        yield 'Page is excluded by integer' => [[
            'exclude' => 5,
        ], false];
        yield 'Other page is excluded' => [[
            'exclude' => '4',
        ], true];
        yield 'Configuration without parameters' => [[
            'configuration' => null,
        ], true];
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromDatabaseUsesConfigurationsRestrictedToBackendGroupsForAdmins(): void
    {
        $backendUser = $this->createMock(BackendUserAuthentication::class);
        $backendUser->expects(self::once())->method('backendCheckLogin');
        $backendUser->method('isAdmin')->willReturn(true);
        $GLOBALS['BE_USER'] = $backendUser;
        $groupResolver = $this->createMock(GroupResolver::class);
        $groupResolver->expects(self::never())->method('resolveGroupsForUser');

        $result = $this->getConfigurationService(
            configurationRepository: $this->getConfigurationRepository(5, [
                $this->getConfigurationRecord([
                    'begroups' => '3',
                ]),
            ]),
            groupResolver: $groupResolver
        )->getConfigurationFromDatabase(5, []);

        self::assertArrayHasKey('default', $result);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromDatabaseSkipsConfigurationsRestrictedToOtherBackendGroups(): void
    {
        $backendUser = $this->createStub(BackendUserAuthentication::class);
        $backendUser->method('isAdmin')->willReturn(false);
        $GLOBALS['BE_USER'] = $backendUser;
        $groupResolver = $this->createStub(GroupResolver::class);
        $groupResolver->method('resolveGroupsForUser')->willReturn([]);

        $result = $this->getConfigurationService(
            configurationRepository: $this->getConfigurationRepository(5, [
                $this->getConfigurationRecord([
                    'begroups' => '3',
                ]),
            ], 0),
            groupResolver: $groupResolver
        )->getConfigurationFromDatabase(5, []);

        self::assertSame([], $result);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromDatabaseAddsSitemapUrlOfSitemapRecord(): void
    {
        $result = $this->getConfigurationService(
            configurationRepository: $this->getConfigurationRepository(1, [
                $this->getConfigurationRecord([
                    'pid' => 1,
                    'sitemap' => 1,
                    'sitemap_url' => ' /sitemap-type/news/sitemap.xml ',
                ]),
            ])
        )->getConfigurationFromDatabase(1, []);

        self::assertSame('/sitemap-type/news/sitemap.xml', $result['default']['subCfg']['sitemapUrl']);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromDatabaseAddsEmptySitemapUrlOfSitemapRecordWithoutUrl(): void
    {
        $result = $this->getConfigurationService(
            configurationRepository: $this->getConfigurationRepository(1, [
                $this->getConfigurationRecord([
                    'pid' => 1,
                    'sitemap' => '1',
                    'sitemap_url' => null,
                ]),
            ])
        )->getConfigurationFromDatabase(1, []);

        self::assertSame('', $result['default']['subCfg']['sitemapUrl']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('noSitemapRecordDataProvider')]
    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromDatabaseAddsNoSitemapUrlToOtherRecords(array $record): void
    {
        $result = $this->getConfigurationService(
            configurationRepository: $this->getConfigurationRepository(5, [$this->getConfigurationRecord($record)])
        )->getConfigurationFromDatabase(5, []);

        self::assertArrayNotHasKey('sitemapUrl', $result['default']['subCfg']);
    }

    public static function noSitemapRecordDataProvider(): iterable
    {
        yield 'Record without sitemap field' => [[]];
        yield 'Sitemap disabled' => [[
            'sitemap' => 0,
            'sitemap_url' => 'https://example.com/sitemap.xml',
        ]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('sitemapRecordPageDataProvider')]
    #[\PHPUnit\Framework\Attributes\Test]
    public function getConfigurationFromDatabaseUsesSitemapRecordOnlyOnItsPage(
        int $pageId,
        bool $expectedToBeProcessed
    ): void {
        $result = $this->getConfigurationService(
            configurationRepository: $this->getConfigurationRepository($pageId, [
                $this->getConfigurationRecord([
                    'pid' => 1,
                    'sitemap' => 1,
                    // pidsonly is not shown for sitemap records, and ignored
                    'pidsonly' => '5',
                ]),
            ], $expectedToBeProcessed ? 1 : 0)
        )->getConfigurationFromDatabase($pageId, []);

        self::assertSame($expectedToBeProcessed, isset($result['default']));
    }

    public static function sitemapRecordPageDataProvider(): iterable
    {
        yield 'Page of the record' => [1, true];
        yield 'Subpage of the record' => [5, false];
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function expandExcludeStringReturnsPageIdsWithoutSubpages(): void
    {
        self::assertSame([3, 5], $this->getConfigurationService()->expandExcludeString('3, 5,3'));
    }

    /**
     * @param int $processedRecords The number of records a configuration is built of
     */
    private function getConfigurationRepository(
        int $pageId,
        array $records,
        int $processedRecords = 1
    ): ConfigurationRepository {
        for ($i = 0; $i < $processedRecords; $i++) {
            GeneralUtility::addInstance(
                TypoScriptStringFactory::class,
                new TypoScriptStringFactory($this->createStub(ContainerInterface::class), new LosslessTokenizer())
            );
        }
        $configurationRepository = $this->createMock(ConfigurationRepository::class);
        $configurationRepository->expects(self::once())
            ->method('getCrawlerConfigurationRecordsFromRootLine')
            ->with($pageId)
            ->willReturn($records);
        return $configurationRepository;
    }

    private function getConfigurationRecord(array $overrides = []): array
    {
        return array_merge([
            'uid' => 7,
            'name' => 'default',
            'begroups' => '',
            'pidsonly' => '',
            'exclude' => '',
            'configuration' => '&L=1',
            'processing_instruction_parameters_ts' => '',
            'processing_instruction_filter' => '',
            'base_url' => '',
            'force_ssl' => '0',
            'fegroups' => '',
        ], $overrides);
    }

    private function getConfigurationService(
        ?UrlService $urlService = null,
        array $extensionSettings = [],
        ?ConfigurationRepository $configurationRepository = null,
        ?GroupResolver $groupResolver = null,
    ): ConfigurationService {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler'] = $extensionSettings;
        if (!$urlService instanceof \AOE\Crawler\Service\UrlService) {
            $urlService = $this->createStub(UrlService::class);
            $urlService->method('compileUrls')->willReturn([]);
        }

        return new ConfigurationService(
            $urlService,
            $configurationRepository ?? $this->createStub(ConfigurationRepository::class),
            $groupResolver ?? $this->createStub(GroupResolver::class),
            new ParameterExpander(),
            new ExcludeStringExpander(),
            $this->createExtensionConfigurationProvider(),
        );
    }

    /**
     * @param array<string, string> $paramSets
     * @param array<string, array<string, string>> $subConfigurations
     */
    private function getPageTsConfig(array $paramSets, array $subConfigurations = []): array
    {
        $configuration = [];
        foreach ($paramSets as $key => $paramSet) {
            $configuration[$key] = $paramSet;
            $configuration[$key . '.'] = $subConfigurations[$key] ?? [];
        }

        return [
            'tx_crawler.' => [
                'crawlerCfg.' => [
                    'paramSets.' => $configuration,
                ],
            ],
        ];
    }

    /**
     * Reads the extension settings from $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['crawler']
     */
    private function createExtensionConfigurationProvider(): ExtensionConfigurationProvider
    {
        return new ExtensionConfigurationProvider(new ExtensionConfiguration());
    }
}
