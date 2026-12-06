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

use AOE\Crawler\Controller\Backend\Helper\CrawlerLogCsvDownload;
use AOE\Crawler\Writer\FileWriter\CsvWriter\Interface\CsvWriterInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ResponseFactory;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(CrawlerLogCsvDownload::class)]
final class CrawlerLogCsvDownloadTest extends UnitTestCase
{
    #[Test]
    public function createsTheCsvOfTheRowsAsDownload(): void
    {
        $csvRows = [[
            'qid' => 12,
        ]];
        $csvWriter = $this->createMock(CsvWriterInterface::class);
        $csvWriter->expects(self::once())->method('arrayToCsv')->with($csvRows)->willReturn("qid\r\n12");

        $response = (new CrawlerLogCsvDownload($csvWriter, new ResponseFactory(), new StreamFactory()))
            ->createResponse($csvRows);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/octet-stream', $response->getHeaderLine('Content-Type'));
        self::assertSame('attachment; filename=CrawlerLog.csv', $response->getHeaderLine('Content-Disposition'));
        self::assertSame("qid\r\n12", (string) $response->getBody());
    }
}
