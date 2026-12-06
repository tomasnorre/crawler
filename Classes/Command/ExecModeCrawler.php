<?php

declare(strict_types=1);

namespace AOE\Crawler\Command;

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

use AOE\Crawler\Domain\Repository\QueueRepository;
use AOE\Crawler\Queue\Handler\CrawlUrlHandler;
use AOE\Crawler\Queue\Message\CrawlUrlMessage;
use AOE\Crawler\Value\CrawlResult;
use AOE\Crawler\Value\QueueEntry;
use AOE\Crawler\Value\QueueParameters;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Crawls the queue entries of "crawler:buildQueue --mode exec" right away and writes the result of each to the output
 *
 * @internal
 */
final readonly class ExecModeCrawler
{
    private const TAB = 9;

    /**
     * Keeps the output of a page that is no crawler result, fx. an error page, readable
     */
    private const MAX_LENGTH_OF_INVALID_RESULT = 30000;

    public function __construct(
        private QueueRepository $queueRepository,
        private CrawlUrlHandler $crawlUrlHandler,
    ) {
    }

    /**
     * @param list<QueueEntry> $queueEntries
     */
    public function crawl(OutputInterface $output, array $queueEntries): void
    {
        $progressBar = new ProgressBar($output);
        foreach ($progressBar->iterate($queueEntries) as $queueEntry) {
            $this->crawlQueueEntry($output, $progressBar, $queueEntry);
        }
        $output->writeln('');
    }

    private function crawlQueueEntry(OutputInterface $output, ProgressBar $progressBar, QueueEntry $queueEntry): void
    {
        $parameters = $queueEntry->getQueueParameters();
        if (!$parameters instanceof QueueParameters) {
            return;
        }

        $progressBar->clear();
        $output->writeln(
            '<info>' . $parameters->getUrl() . $this->getProcessingInstructionsText($parameters) . ' => </info>'
        );
        $progressBar->display();

        // Bypass the message queue and crawl the entry right away
        $queueId = $this->queueRepository->add($queueEntry->toFieldArray());
        $result = ($this->crawlUrlHandler)(new CrawlUrlMessage($queueId));

        $progressBar->clear();
        $this->writeCrawlResult($output, $result);
        $progressBar->display();
    }

    private function getProcessingInstructionsText(QueueParameters $parameters): string
    {
        $processingInstructions = $parameters->getProcessingInstructions();
        if (empty($processingInstructions[0])) {
            return '';
        }
        return ' (' . implode(',', $processingInstructions) . ')';
    }

    private function writeCrawlResult(OutputInterface $output, ?CrawlResult $result): void
    {
        if (!$result?->hasCrawlerData()) {
            $output->writeln(
                '<error>Error checking Crawler Result:  ' . $this->getInvalidResultText($result) . '...'
                . PHP_EOL . '</error>' . PHP_EOL
            );
            return;
        }

        $logIndentation = chr(self::TAB) . chr(self::TAB);
        $log = $result->getLog();
        $logText = $log === [] ? '' : $logIndentation . implode(PHP_EOL . $logIndentation, $log);
        $output->writeln('<info>OK: ' . $logText . '</info>' . PHP_EOL);
    }

    /**
     * The content of the result as one line of text without HTML
     */
    private function getInvalidResultText(?CrawlResult $result): string
    {
        $content = $result?->getContent();
        $content = is_string($content) ? $content : json_encode($content, JSON_THROW_ON_ERROR);
        $text = (string) preg_replace('/\s+/', ' ', strip_tags($content));

        return substr($text, 0, self::MAX_LENGTH_OF_INVALID_RESULT);
    }
}
