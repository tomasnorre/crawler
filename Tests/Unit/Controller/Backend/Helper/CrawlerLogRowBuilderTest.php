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
use AOE\Crawler\Controller\Backend\Helper\CrawlerLogRowBuilder;
use AOE\Crawler\Value\CrawlResult;
use AOE\Crawler\Value\QueueEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(CrawlerLogRowBuilder::class)]
class CrawlerLogRowBuilderTest extends UnitTestCase
{
    private CrawlerLogRowBuilder $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new CrawlerLogRowBuilder(
            $this->createStub(IconFactory::class),
            $this->createStub(BackendModuleUrlBuilder::class)
        );
    }

    public static function rowDefaultsDataProvider(): iterable
    {
        yield 'neither result log nor frontend variables' => [false, false, 9];
        yield 'result log replaces scheduled and execution time' => [true, false, 8];
        yield 'frontend variables add three columns' => [false, true, 12];
        yield 'result log and frontend variables' => [true, true, 11];
    }

    #[DataProvider('rowDefaultsDataProvider')]
    #[Test]
    public function getRowDefaultsSetsColumnSpan(
        bool $showResultLog,
        bool $showFeVars,
        int $expectedColSpan
    ): void {
        self::assertSame([
            'titleRowSpan' => 1,
            'colSpan' => $expectedColSpan,
        ], $this->subject->getRowDefaults($showResultLog, $showFeVars));
    }

    #[Test]
    public function buildRowDataShowsResultLog(): void
    {
        $result = CrawlResult::fromContent([
            'log' => ['User Groups: 1', 'Second line'],
        ]);

        self::assertSame([
            'result_log' => 'User Groups: 1' . chr(10) . 'Second line',
            'result_status' => 'OK',
            'url' => 'https://example.com/?a=1&amp;b=2',
            'feUserGroupList' => '1,2',
            'procInstructions' => 'tx_indexedsearch_reindex; tx_other',
            'set_id' => '34',
        ], $this->buildRowData(true, 'OK', $result, [
            'url' => 'https://example.com/?a=1&b=2',
            'feUserGroupList' => '1,2',
            'procInstructions' => ['tx_indexedsearch_reindex', 'tx_other'],
        ]));
    }

    #[Test]
    public function buildRowDataShowsEmptyResultLogOfEntryNotCrawled(): void
    {
        self::assertSame('', $this->buildRowData(true, '-', null)['result_log']);
    }

    #[Test]
    public function buildRowDataShowsTimesWithoutResultLog(): void
    {
        $rowData = $this->buildRowData(false, '-', null);

        self::assertArrayNotHasKey('result_log', $rowData);
        self::assertSame('-', $rowData['scheduled']);
        self::assertSame('-', $rowData['exec_time']);
    }

    #[Test]
    public function buildRowDataShortensStatus(): void
    {
        self::assertSame(
            str_repeat('a', 50) . '...',
            $this->buildRowData(true, str_repeat('a', 60), null)['result_status']
        );
    }

    public static function parametersDataProvider(): iterable
    {
        yield 'no parameters' => [
            'parameters' => [],
            'expected' => [
                'url' => '',
                'feUserGroupList' => '',
                'procInstructions' => '',
            ],
        ];
        yield 'URL before alternative URL' => [
            'parameters' => [
                'url' => '/url',
                'alturl' => '/alternative',
            ],
            'expected' => [
                'url' => '/url',
                'feUserGroupList' => '',
                'procInstructions' => '',
            ],
        ];
        yield 'quotes of URL are escaped for HTML5' => [
            'parameters' => [
                'url' => '/?a="b"&c=\'d\'',
            ],
            'expected' => [
                'url' => '/?a=&quot;b&quot;&amp;c=&apos;d&apos;',
                'feUserGroupList' => '',
                'procInstructions' => '',
            ],
        ];
        yield 'alternative URL' => [
            'parameters' => [
                'alturl' => '/alternative',
            ],
            'expected' => [
                'url' => '/alternative',
                'feUserGroupList' => '',
                'procInstructions' => '',
            ],
        ];
        yield 'alternative URL if the URL is empty' => [
            'parameters' => [
                'url' => '',
                'alturl' => '/alternative',
            ],
            'expected' => [
                'url' => '/alternative',
                'feUserGroupList' => '',
                'procInstructions' => '',
            ],
        ];
        yield 'alternative URL is a number' => [
            'parameters' => [
                'alturl' => 5,
            ],
            'expected' => [
                'url' => '5',
                'feUserGroupList' => '',
                'procInstructions' => '',
            ],
        ];
        yield 'alternative URL is no string' => [
            'parameters' => [
                'alturl' => ['/alternative'],
            ],
            'expected' => [
                'url' => '',
                'feUserGroupList' => '',
                'procInstructions' => '',
            ],
        ];
        yield 'frontend user groups and processing instructions' => [
            'parameters' => [
                'url' => '/',
                'feUserGroupList' => '1,2',
                'procInstructions' => ['tx_indexedsearch_reindex', 'tx_other'],
            ],
            'expected' => [
                'url' => '/',
                'feUserGroupList' => '1,2',
                'procInstructions' => 'tx_indexedsearch_reindex; tx_other',
            ],
        ];
        yield 'processing instructions are no array' => [
            'parameters' => [
                'url' => '/',
                'procInstructions' => 'tx_indexedsearch_reindex',
            ],
            'expected' => [
                'url' => '/',
                'feUserGroupList' => '',
                'procInstructions' => '',
            ],
        ];
    }

    #[DataProvider('parametersDataProvider')]
    #[Test]
    public function buildRowDataReadsParameters(array $parameters, array $expected): void
    {
        $rowData = $this->buildRowData(true, 'OK', null, $parameters);

        self::assertSame($expected, [
            'url' => $rowData['url'],
            'feUserGroupList' => $rowData['feUserGroupList'],
            'procInstructions' => $rowData['procInstructions'],
        ]);
    }

    public static function feVarsDataProvider(): iterable
    {
        yield 'frontend variables of the result' => [
            'result' => CrawlResult::fromContent([
                'vars' => [
                    'id' => 5,
                    'gr_list' => '0,-2,1',
                ],
            ]),
            'expected' => [
                'tsfe_id' => 5,
                'tsfe_gr_list' => '0,-2,1',
            ],
        ];
        yield 'result without frontend variables' => [
            'result' => CrawlResult::fromContent([]),
            'expected' => [
                'tsfe_id' => '',
                'tsfe_gr_list' => '',
            ],
        ];
        yield 'entry not crawled' => [
            'result' => null,
            'expected' => [
                'tsfe_id' => '',
                'tsfe_gr_list' => '',
            ],
        ];
    }

    #[DataProvider('feVarsDataProvider')]
    #[Test]
    public function addFrontendVariablesAddsTheFrontendVariablesOfTheResult(?CrawlResult $result, array $expected): void
    {
        self::assertSame(
            [
                'url' => '/',
            ] + $expected,
            (new \ReflectionMethod($this->subject, 'addFrontendVariables'))->invoke($this->subject, true, $result, [
                'url' => '/',
            ])
        );
    }

    #[Test]
    public function addFrontendVariablesAddsNothingIfFrontendVariablesAreNotShown(): void
    {
        $result = CrawlResult::fromContent([
            'vars' => [
                'id' => 5,
            ],
        ]);

        self::assertSame(
            [
                'url' => '/',
            ],
            (new \ReflectionMethod($this->subject, 'addFrontendVariables'))->invoke($this->subject, false, $result, [
                'url' => '/',
            ])
        );
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    private function buildRowData(
        bool $showResultLog,
        string $resultStatus,
        ?CrawlResult $result,
        array $parameters = []
    ): array {
        return (new \ReflectionMethod($this->subject, 'buildRowData'))->invoke($this->subject, new QueueEntry(
            parameters: (string) json_encode($parameters),
            setId: 34,
        ), $showResultLog, $resultStatus, $result);
    }
}
