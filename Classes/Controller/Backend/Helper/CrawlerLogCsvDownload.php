<?php

declare(strict_types=1);

namespace AOE\Crawler\Controller\Backend\Helper;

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

use AOE\Crawler\Writer\FileWriter\CsvWriter\Interface\CsvWriterInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Creates the CSV file of the Crawler log as download.
 *
 * @internal
 */
final readonly class CrawlerLogCsvDownload
{
    public const FILE_NAME = 'CrawlerLog.csv';

    public function __construct(
        private CsvWriterInterface $csvWriter,
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
    ) {
    }

    /**
     * @param non-empty-list<array<string, mixed>> $csvRows
     */
    public function createResponse(array $csvRows): ResponseInterface
    {
        return $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/octet-stream')
            ->withHeader('Content-Disposition', 'attachment; filename=' . self::FILE_NAME)
            ->withBody($this->streamFactory->createStream($this->csvWriter->arrayToCsv($csvRows)));
    }
}
