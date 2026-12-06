<?php

declare(strict_types=1);

namespace AOE\Crawler\Controller\Backend\Value;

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

use AOE\Crawler\Controller\Backend\Helper\RequestHelper;
use AOE\Crawler\Utility\ArrayUtility;
use Psr\Http\Message\ServerRequestInterface;

/**
 * What the editor asked the Start Crawling backend module for.
 *
 * @internal
 */
final readonly class StartCrawlingRequest
{
    /**
     * @param list<string> $configurationSelection The names of the configurations selected in the configuration select box
     * @param string $scheduledTime The option of the "Scheduled" select box: "now", "midnight" or "04:00"
     */
    public function __construct(
        public int $pageUid = -1,
        public array $configurationSelection = [],
        public int $crawlingDepth = 0,
        public string $scheduledTime = 'now',
        public bool $isCrawlRequested = false,
        public bool $isDownloadRequested = false,
    ) {
    }

    public static function fromRequest(ServerRequestInterface $request): self
    {
        return new self(
            pageUid: ArrayUtility::getInt($request->getQueryParams(), 'id', -1),
            configurationSelection: self::getConfigurationSelection($request),
            crawlingDepth: RequestHelper::getIntFromRequest($request, 'crawlingDepth'),
            scheduledTime: RequestHelper::getStringFromRequest($request, 'tstamp', 'now'),
            isCrawlRequested: RequestHelper::getBoolFromRequest($request, '_crawl'),
            isDownloadRequested: RequestHelper::getBoolFromRequest($request, '_download'),
        );
    }

    /**
     * A selection of only one empty value counts as no selection
     */
    public function isConfigurationSelected(): bool
    {
        return count($this->configurationSelection) > 1 || !empty($this->configurationSelection[0]);
    }

    /**
     * @return list<string>
     */
    private static function getConfigurationSelection(ServerRequestInterface $request): array
    {
        $configurationNames = array_filter(
            RequestHelper::getArrayFromRequest($request, 'configurationSelection'),
            is_string(...)
        );
        return array_values($configurationNames);
    }
}
