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
 * What the editor asked the Crawler log backend module for.
 *
 * @internal
 */
final readonly class CrawlerLogRequest
{
    public function __construct(
        public int $pageUid = -1,
        public int $setId = 0,
        public ?int $queueIdToShow = null,
        public ?int $queueIdToRecrawl = null,
        public string $logDisplay = 'all',
        public int $itemsPerPage = 10,
        public bool $showResultLog = false,
        public bool $showFeVars = false,
        public int $logDepth = 0,
        public bool $isCsvExportRequested = false,
        public bool $isFlushRequested = false,
    ) {
    }

    public static function fromRequest(ServerRequestInterface $request): self
    {
        $parsedBody = $request->getParsedBody();
        $parsedBody = is_array($parsedBody) ? $parsedBody : [];
        // Only the buttons of the forms flush the queue, so the flush values are only read from the parsed body
        $isFlushVisibleRequested = !empty($parsedBody['_flush']);
        $isFlushAllRequested = !empty($parsedBody['_flush_all']);

        return new self(
            pageUid: ArrayUtility::getInt($request->getQueryParams(), 'id', -1),
            setId: RequestHelper::getIntFromRequest($request, 'setID'),
            queueIdToShow: self::getQueueId($request, 'qid_details'),
            queueIdToRecrawl: self::getQueueId($request, 'qid_read'),
            logDisplay: self::getLogDisplay($request, $isFlushVisibleRequested, $isFlushAllRequested),
            itemsPerPage: RequestHelper::getIntFromRequest($request, 'itemsPerPage', 10),
            showResultLog: RequestHelper::getBoolFromRequest($request, 'ShowResultLog'),
            showFeVars: RequestHelper::getBoolFromRequest($request, 'ShowFeVars'),
            logDepth: RequestHelper::getIntFromRequest($request, 'logDepth'),
            isCsvExportRequested: RequestHelper::getBoolFromRequest($request, '_csv'),
            isFlushRequested: $isFlushVisibleRequested || $isFlushAllRequested,
        );
    }

    private static function getQueueId(ServerRequestInterface $request, string $key): ?int
    {
        $queueId = RequestHelper::getIntFromRequest($request, $key);
        return $queueId > 0 ? $queueId : null;
    }

    /**
     * Flushing all entries also switches the log display to all entries, flushing the visible entries keeps it
     */
    private static function getLogDisplay(
        ServerRequestInterface $request,
        bool $isFlushVisibleRequested,
        bool $isFlushAllRequested
    ): string {
        if ($isFlushAllRequested && !$isFlushVisibleRequested) {
            return 'all';
        }
        return RequestHelper::getStringFromRequest($request, 'displayLog', 'all');
    }
}
