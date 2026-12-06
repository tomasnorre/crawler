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

/**
 * A page of the page tree shown in the Crawler log.
 *
 * @internal
 */
final readonly class CrawlerLogPage
{
    /**
     * @param string $titleHtml The icon and the escaped title of the page, indented by its depth in the page tree
     */
    public function __construct(
        public int $pageUid,
        public string $titleHtml,
    ) {
    }
}
