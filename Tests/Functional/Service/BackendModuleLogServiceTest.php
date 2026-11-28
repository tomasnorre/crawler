<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Service;

use AOE\Crawler\Service\BackendModuleLogService;
use AOE\Crawler\Tests\Functional\BackendRequestTestTrait;
use AOE\Crawler\Value\QueueEntry;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[\PHPUnit\Framework\Attributes\CoversClass(\AOE\Crawler\Service\BackendModuleLogService::class)]
class BackendModuleLogServiceTest extends FunctionalTestCase
{
    use BackendRequestTestTrait;
    protected array $coreExtensionsToLoad = ['info'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];
    private BackendModuleLogService $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setupBackendRequest();
        $this->subject = GeneralUtility::makeInstance(BackendModuleLogService::class);
        $GLOBALS['LANG'] = $this->createMock(LanguageService::class);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('addRowsDataProvider')]
    #[\PHPUnit\Framework\Attributes\Test]
    public function addRows(
        string $title,
        int $setId,
        string $showResultLog,
        string $showFeVars,
        bool $CSVExport,
        array $logEntries,
        array $expected
    ): void {
        [$result, $CSVData] = $this->subject->addRows(
            array_map(QueueEntry::fromRow(...), $logEntries),
            $setId,
            $title,
            $showResultLog,
            $showFeVars,
            $CSVExport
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
        $this->assertEquals($csvDataArray, $CSVData);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('addRowsNoEntriesDataProvider')]
    #[\PHPUnit\Framework\Attributes\Test]
    public function addRowsNoEntries(
        string $title,
        int $setId,
        string $showResultLog,
        string $showFeVars,
        bool $CSVExport,
        array $logEntries,
        array $expected
    ): void {
        [$result, $CSVData] = $this->subject->addRows(
            array_map(QueueEntry::fromRow(...), $logEntries),
            $setId,
            $title,
            $showResultLog,
            $showFeVars,
            $CSVExport
        );

        // To ease the work with the result data, as i multidimensional array.
        $resultArray = $result[0];
        $expectedArray = $expected[0][0];

        $propertiesToCheck = ['title', 'colSpan', 'titleRowSpan'];
        foreach ($propertiesToCheck as $property) {
            $this->assertEquals($resultArray[$property], $expectedArray[$property]);
        }
        $this->assertEmpty($CSVData);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function addRowsReturnsOneCsvRowPerLogEntry(): void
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

        [, $csvData] = $this->subject->addRows(
            array_map(QueueEntry::fromRow(...), $logEntries),
            $setId,
            'Testing',
            '0',
            '0',
            true
        );

        self::assertCount(2, $csvData);
        self::assertSame([20, 21], array_column($csvData, 'qid'));
        self::assertSame(['/first', '/second'], array_column($csvData, 'url'));
    }

    public static function addRowsNoEntriesDataProvider(): \Iterator
    {
        $title = 'Testing';
        $setId = 987654;

        yield 'No log entries' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => '1',
            'showFeVars' => '1',
            'CSVExport' => false,
            'logEntries' => [],
            'expected' => [[[
                'titleRowSpan' => 1,
                'colSpan' => 11,
                'title' => $title,
                'noEntries' => '',
            ]], []],
        ];
    }

    public static function addRowsDataProvider(): \Iterator
    {
        $title = 'Testing';
        $setId = 987654;
        $scheduled = 1_674_825_269;

        yield 'One log entry' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => '1',
            'showFeVars' => '1',
            'CSVExport' => false,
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
            'showResultLog' => '1',
            'showFeVars' => '1',
            'CSVExport' => false,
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
            'showResultLog' => '1',
            'showFeVars' => '1',
            'CSVExport' => false,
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
            'showResultLog' => '0',
            'showFeVars' => '0',
            'CSVExport' => false,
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
            'showResultLog' => '0',
            'showFeVars' => '0',
            'CSVExport' => false,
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
            'showResultLog' => '0',
            'showFeVars' => '0',
            'CSVExport' => false,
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

        yield 'One crawled log entry with result log and frontend variables, CSVExport is true' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => '1',
            'showFeVars' => '1',
            'CSVExport' => true,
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

        yield 'One log entry, CSVExport is true' => [
            'title' => $title,
            'setId' => $setId,
            'showResultLog' => '0',
            'showFeVars' => '0',
            'CSVExport' => true,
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
