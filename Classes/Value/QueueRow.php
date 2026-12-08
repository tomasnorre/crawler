<?php

declare(strict_types=1);

namespace AOE\Crawler\Value;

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

/**
 * One row of the crawler information in the backend module and in `crawler:buildQueue`:
 * a page with one of its configurations, or with the reason why it has none
 *
 * @internal
 *
 * @psalm-api Read by Resources/Private/Templates/Backend/ShowCrawlerInformation.html
 */
final readonly class QueueRow
{
    /**
     * @param string $pageTitleHTML The icon and tree lines of the page, as rendered by the PageTreeView of TYPO3
     * @param list<string> $configuredParameters The parameters as written in the configuration, fx. ['&L=[0|1]']
     * @param ExpandedParameters $expandedParameters Empty if the rows are not rendered, see CrawlRun->areQueueRowsRendered
     * @param list<UrlListEntry> $urls
     * @param list<string> $options
     * @param array<array-key, mixed> $processingInstructionParameters
     */
    public function __construct(
        public string $pageTitle = '',
        public string $pageTitleHTML = '',
        public string $message = '',
        public string $configurationKey = '',
        public array $configuredParameters = [],
        public ExpandedParameters $expandedParameters = new ExpandedParameters(),
        public array $urls = [],
        public array $options = [],
        public array $processingInstructionParameters = [],
    ) {
    }
}
