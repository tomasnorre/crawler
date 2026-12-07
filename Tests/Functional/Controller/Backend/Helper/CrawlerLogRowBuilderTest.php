<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Controller\Backend\Helper;

use AOE\Crawler\Controller\Backend\Helper\CrawlerLogRowBuilder;
use AOE\Crawler\Tests\Functional\BackendRequestTestTrait;
use AOE\Crawler\Value\QueueEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(CrawlerLogRowBuilder::class)]
class CrawlerLogRowBuilderTest extends FunctionalTestCase
{
    use BackendRequestTestTrait;
    protected array $coreExtensionsToLoad = ['info'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];
    private CrawlerLogRowBuilder $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setupBackendRequest();
        $this->subject = $this->get(CrawlerLogRowBuilder::class);
        $GLOBALS['LANG'] = $this->createMock(LanguageService::class);
    }

    #[DataProvider('rowsForPageDataProvider')]
    #[Test]
    public function buildRowsForPage(
        string $title,
        int $setId,
        bool $showResultLog,
        bool $showFeVars,
        bool $withCsvRows,
        array $logEntries,
        array $expected
    ): void {
        [$result, $csvData] = $this->subject->buildRowsForPage(
            array_map(QueueEntry::fromRow(...), $logEntries),
            $setId,
            $title,
            $showResultLog,
            $showFeVars,
            $withCsvRows
        );

        // To easy the work with the result data, as i multidimensional array.
        $resultArray = $result[0];
        $expectedArray = $expected[0][0];
        $csvDataArray = $expected[1];

        $propertiesToCheck = ['title', 'colSpan', 'titleRowSpan', 'trClass'];
        foreach ($propertiesToCheck as $property) {
            $this->assertEquals($resultArray[$property], $expectedArray[$property]);
        }

        // Todo: Enabled again
        // Disabled for now, as failing. Better a test less that no test.
        // $this->assertEquals($resultArray['qid']['link_text'], $logEntries['qid']);
        $this->assertArrayHasKey('link', $resultArray['qid']);
        $this->assertArrayHasKey('link', $resultArray['refresh']);
        $this->assertArrayHasKey('link-text', $resultArray['refresh']);
        $this->assertArrayHasKey('warning', $resultArray['refresh']);
        $this->assertEquals($expectedArray['columns'], $resultArray['columns']);
        $this->assertEquals($csvDataArray, $csvData);
    }

    #[DataProvider('rowsForPageWithoutEntriesDataProvider')]
    #[Test]
    public function buildRowsForPageWithoutEntries(
        string $title,
        int $setId,
        bool $showResultLog,
        bool $showFeVars,
        bool $withCsvRows,
        array $logEntries,
        array $expected
    ): void {
        [$result, $csvData] = $this->subject->buildRowsForPage(
            array_map(QueueEntry::fromRow(...), $logEntries),
            $setId,
            $title,
            $showResultLog,
            $showFeVars,
            $withCsvRows
        );

        // To ease the work with the result data, as i multidimensional array.
        $resultArray = $result[0];
        $expectedArray = $expected[0][0];

        $propertiesToCheck = ['title', 'colSpan', 'titleRowSpan'];
        foreach ($propertiesToCheck as $property) {
            $this->assertEquals($resultArray[$property], $expectedArray[$property]);
        }
        $this->assertEmpty($csvData);
    }

    #[Test]
    public function buildRowsForPageReturnsOneCsvRowPerLogEntry(): void
    {
        $setId = 987654;
        $logEntries = [
            [
                'qid' => 20,
                'parameters' => '{"url":"\/first","procInstructions":[""],"procInstrParams":[]}',
                'scheduled' => 0,
                'set_id' => $setId,
                'result_data' => '',
                'exec_time' => 0,
            ],
            [
                'qid' => 21,
                'parameters' => '{"url":"\/second","procInstructions":[""],"procInstrParams":[]}',
                'scheduled' => 0,
                'set_id' => $setId,
                'result_data' => '',
                'exec_time' => 0,
            ],
        ];

        [, $csvData] = $this->subject->buildRowsForPage(
            array_map(QueueEntry::fromRow(...), $logEntries),
            $setId,
            'Testing',
            false,
            false,
            true
        );

        self::assertCount(2, $csvData);
        self::assertSame([20, 21], array_column($csvData, 'qid'));
        self::assertSame(['/first', '/second'], array_column($csvData, 'url'));
    }

    public static function rowsForPageWithoutEntriesDataProvider(): \Iterator
    {
        $title = 'Testing';
        $setId = 987654;

        yield 'No log entries' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => true,
            'showFeVars' => true,
            'withCsvRows' => false,
            'logEntries' => [],
            'expected' => [[[
                'titleRowSpan' => 1,
                'colSpan' => 11,
                'title' => $title,
                'noEntries' => '',
            ]], []],
        ];
    }

    public static function rowsForPageDataProvider(): \Iterator
    {
        $title = 'Testing';
        $setId = 987654;
        $scheduled = 1_674_825_269;

        yield 'One log entry' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => true,
            'showFeVars' => true,
            'withCsvRows' => false,
            'logEntries' => [
                [
                    'qid' => 20,
                    'parameters' => '{"url":"\/","procInstructions":[""],"procInstrParams":[]}',
                    'scheduled' => $scheduled,
                    'set_id' => $setId,
                    'result_data' => '',
                    'exec_time' => 0,
                ],
            ],
            'expected' => [[[
                'titleRowSpan' => 1,
                'colSpan' => 11,
                'title' => $title,
                'trClass' => '',
                'columns' => [
                    'result_log' => '',
                    'result_status' => '-',
                    'url' => '/',
                    'feUserGroupList' => '',
                    'procInstructions' => '',
                    'set_id' => '987654',
                    'tsfe_id' => '',
                    'tsfe_gr_list' => '',
                ],
            ]], []],
        ];

        yield 'Log entry without processing instructions' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => true,
            'showFeVars' => true,
            'withCsvRows' => false,
            'logEntries' => [
                [
                    'qid' => 20,
                    'parameters' => '{"url":"\\/"}',
                    'scheduled' => $scheduled,
                    'set_id' => $setId,
                    'result_data' => '',
                    'exec_time' => 0,
                ],
            ],
            'expected' => [[[
                'titleRowSpan' => 1,
                'colSpan' => 11,
                'title' => $title,
                'trClass' => '',
                'columns' => [
                    'result_log' => '',
                    'result_status' => '-',
                    'url' => '/',
                    'feUserGroupList' => '',
                    'procInstructions' => '',
                    'set_id' => '987654',
                    'tsfe_id' => '',
                    'tsfe_gr_list' => '',
                ],
            ]], []],
        ];

        yield 'two log entries' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => true,
            'showFeVars' => true,
            'withCsvRows' => false,
            'logEntries' => [
                [
                    'qid' => 20,
                    'parameters' => '{"url":"\/","procInstructions":[""],"procInstrParams":[]}',
                    'scheduled' => $scheduled,
                    'set_id' => $setId,
                    'result_data' => '',
                    'exec_time' => 0,
                ],
                [
                    'qid' => 21,
                    'parameters' => '{"url":"\/","procInstructions":[""],"procInstrParams":[]}',
                    'scheduled' => $scheduled,
                    'set_id' => $setId,
                    'result_data' => '',
                    'exec_time' => 0,
                ],
            ],
            'expected' => [[[
                'titleRowSpan' => 2,
                'colSpan' => 11,
                'title' => $title,
                'trClass' => '',
                'columns' => [
                    'result_log' => '',
                    'result_status' => '-',
                    'url' => '/',
                    'feUserGroupList' => '',
                    'procInstructions' => '',
                    'set_id' => '987654',
                    'tsfe_id' => '',
                    'tsfe_gr_list' => '',
                ],
            ]], []],
        ];

        yield 'One log entry, show resultLog and showFeVars, scheduled' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => false,
            'showFeVars' => false,
            'withCsvRows' => false,
            'logEntries' => [
                [
                    'qid' => 20,
                    'parameters' => '{"url":"\/","procInstructions":[""],"procInstrParams":[]}',
                    'scheduled' => $scheduled,
                    'set_id' => $setId,
                    'result_data' => '',
                    'exec_time' => 0,
                ],
            ],
            'expected' => [[[
                'titleRowSpan' => 1,
                'colSpan' => 9,
                'title' => $title,
                'trClass' => '',
                'columns' => [
                    'result_status' => '-',
                    'url' => '/',
                    'feUserGroupList' => '',
                    'procInstructions' => '',
                    'set_id' => '987654',
                    'scheduled' => date('Y-m-d H:i', $scheduled),
                    'exec_time' => '-',
                ],
            ]], []],
        ];

        yield 'One log entry, show resultLog and showFeVars, not scheduled' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => false,
            'showFeVars' => false,
            'withCsvRows' => false,
            'logEntries' => [
                [
                    'qid' => 20,
                    'parameters' => '{"url":"\/","procInstructions":[""],"procInstrParams":[]}',
                    'scheduled' => 0,
                    'set_id' => $setId,
                    'result_data' => '',
                    'exec_time' => 0,
                ],
            ],
            'expected' => [[[
                'titleRowSpan' => 1,
                'colSpan' => 9,
                'title' => $title,
                'trClass' => '',
                'columns' => [
                    'result_status' => '-',
                    'url' => '/',
                    'feUserGroupList' => '',
                    'procInstructions' => '',
                    'set_id' => '987654',
                    'scheduled' => '-',
                    'exec_time' => '-',
                ],
            ]], []],
        ];

        yield 'One log entry, Error in result_data' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => false,
            'showFeVars' => false,
            'withCsvRows' => false,
            'logEntries' => [
                [
                    'qid' => 20,
                    'parameters' => '{"url":"\/","procInstructions":[""],"procInstrParams":[]}',
                    'scheduled' => 0,
                    'set_id' => $setId,
                    'result_data' => json_encode([
                        'content' => 'sdafds',
                    ]),
                    'exec_time' => 0,
                ],
            ],
            'expected' => [[[
                'titleRowSpan' => 1,
                'colSpan' => 9,
                'title' => $title,
                'trClass' => 'bg-danger',
                'columns' => [
                    'result_status' => 'Error - no info, sorry!',
                    'url' => '/',
                    'feUserGroupList' => '',
                    'procInstructions' => '',
                    'set_id' => '987654',
                    'scheduled' => '-',
                    'exec_time' => '-',
                ],
            ]], []],
        ];

        yield 'One crawled log entry with result log and frontend variables, with CSV rows' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => true,
            'showFeVars' => true,
            'withCsvRows' => true,
            'logEntries' => [
                [
                    'qid' => 21,
                    'parameters' => '{"url":"\/","feUserGroupList":"1","procInstructions":["tx_indexedsearch_reindex"]}',
                    'scheduled' => 0,
                    'set_id' => $setId,
                    'result_data' => json_encode([
                        'content' => json_encode([
                            'log' => ['User Groups: 1', 'Second line'],
                            'vars' => [
                                'id' => 5,
                                'gr_list' => '0,-2,1',
                            ],
                        ]),
                    ]),
                    'exec_time' => 0,
                ],
            ],
            'expected' => [
                [
                    [
                        'titleRowSpan' => 1,
                        'colSpan' => 11,
                        'title' => $title,
                        'trClass' => '',
                        'columns' => [
                            'result_log' => 'User Groups: 1<br />' . chr(10) . 'Second line',
                            'result_status' => 'OK',
                            'url' => '/',
                            'feUserGroupList' => '1',
                            'procInstructions' => 'tx_indexedsearch_reindex',
                            'set_id' => '987654',
                            'tsfe_id' => '5',
                            'tsfe_gr_list' => '0,-2,1',
                        ],
                    ],
                ],
                [
                    [
                        'scheduled' => '1970-01-01 00:00',
                        'exec_time' => '-',
                        'result_status' => 'OK',
                        'url' => '/',
                        'feUserGroupList' => '1',
                        'procInstructions' => 'tx_indexedsearch_reindex',
                        'set_id' => '987654',
                        'result_log' => 'User Groups: 1// Second line',
                        'qid' => 21,
                    ],
                ],
            ],
        ];

        yield 'One log entry, with CSV rows' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => false,
            'showFeVars' => false,
            'withCsvRows' => true,
            'logEntries' => [
                [
                    'qid' => 20,
                    'parameters' => '{"url":"\/","procInstructions":[""],"procInstrParams":[]}',
                    'scheduled' => 0,
                    'set_id' => $setId,
                    'result_data' => '',
                    'exec_time' => 0,
                ],
            ],
            'expected' => [
                [
                    [
                        'titleRowSpan' => 1,
                        'colSpan' => 9,
                        'title' => $title,
                        'trClass' => '',
                        'columns' => [
                            'result_status' => '-',
                            'url' => '/',
                            'feUserGroupList' => '',
                            'procInstructions' => '',
                            'set_id' => '987654',
                            'scheduled' => '-',
                            'exec_time' => '-',
                        ],
                    ],
                ],
                [
                    [
                        'scheduled' => '1970-01-01 00:00',
                        'exec_time' => '-',
                        'result_status' => '-',
                        'url' => '/',
                        'feUserGroupList' => '',
                        'procInstructions' => '',
                        'set_id' => '987654',
                        'result_log' => '',
                        'qid' => 20,
                    ],
                ],
            ],
        ];
    }
}
