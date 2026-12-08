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
     * @param list<UrlListEntry> $urls
     * @param list<string> $options
     */
    public function __construct(
        public string $pageTitle = '',
        public string $pageTitleHTML = '',
        public string $message = '',
        public string $configurationKey = '',
        public string $parameterConfig = '',
        public string $valuesExpanded = '',
        public array $urls = [],
        public array $options = [],
        public string $parameters = '',
    ) {
    }
}
