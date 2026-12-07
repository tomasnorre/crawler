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

use AOE\Crawler\Value\TypedArray;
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
        $typedRequest = new TypedRequest($request);

        return new self(
            pageUid: (new TypedArray($request->getQueryParams()))->getInt('id', -1),
            setId: $typedRequest->getInt('setID'),
            queueIdToShow: self::getQueueId($typedRequest, 'qid_details'),
            queueIdToRecrawl: self::getQueueId($typedRequest, 'qid_read'),
            logDisplay: self::getLogDisplay($typedRequest, $isFlushVisibleRequested, $isFlushAllRequested),
            itemsPerPage: $typedRequest->getInt('itemsPerPage', 10),
            showResultLog: $typedRequest->getBool('ShowResultLog'),
            showFeVars: $typedRequest->getBool('ShowFeVars'),
            logDepth: $typedRequest->getInt('logDepth'),
            isCsvExportRequested: $typedRequest->getBool('_csv'),
            isFlushRequested: $isFlushVisibleRequested || $isFlushAllRequested,
        );
    }

    private static function getQueueId(TypedRequest $typedRequest, string $key): ?int
    {
        $queueId = $typedRequest->getInt($key);
        return $queueId > 0 ? $queueId : null;
    }

    /**
     * Flushing all entries also switches the log display to all entries, flushing the visible entries keeps it
     */
    private static function getLogDisplay(
        TypedRequest $typedRequest,
        bool $isFlushVisibleRequested,
        bool $isFlushAllRequested
    ): string {
        if ($isFlushAllRequested && !$isFlushVisibleRequested) {
            return 'all';
        }
        return $typedRequest->getString('displayLog', 'all');
    }
}
