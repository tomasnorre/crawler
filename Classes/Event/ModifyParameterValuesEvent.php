<?php

declare(strict_types=1);

namespace AOE\Crawler\Event;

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

/**
 * Lets listeners change the values of a parameter of a crawler configuration, fx. to expand their own placeholder.
 *
 * A parameter value in square brackets is split by "|" into parts, fx. "&tx_example=[1-3|_MY_PLACEHOLDER]" has the
 * parts "1-3" and "_MY_PLACEHOLDER". The event is dispatched for each part. getValues() returns what the crawler
 * made of the part: the numbers of a range, the uids of a "_TABLE:" part, or else the part itself.
 *
 * @psalm-api PSR-14 event for integrators
 */
final class ModifyParameterValuesEvent
{
    /**
     * @param list<int|string> $values
     */
    public function __construct(
        private readonly string $parameterName,
        private readonly string $part,
        private readonly int $pageUid,
        private array $values,
    ) {
    }

    /**
     * The name of the parameter, fx. "tx_example"
     */
    public function getParameterName(): string
    {
        return $this->parameterName;
    }

    /**
     * The part of the parameter value, without spaces around it, fx. "_MY_PLACEHOLDER"
     */
    public function getPart(): string
    {
        return $this->part;
    }

    /**
     * The page the URLs are built for
     */
    public function getPageUid(): int
    {
        return $this->pageUid;
    }

    /**
     * @return list<int|string>
     */
    public function getValues(): array
    {
        return $this->values;
    }

    /**
     * @param list<int|string> $values
     */
    public function setValues(array $values): void
    {
        $this->values = $values;
    }
}
