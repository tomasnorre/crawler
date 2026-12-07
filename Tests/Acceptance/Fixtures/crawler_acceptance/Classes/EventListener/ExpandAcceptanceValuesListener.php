<?php

declare(strict_types=1);

namespace AOE\CrawlerAcceptance\EventListener;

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

use AOE\Crawler\Event\ModifyParameterValuesEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Expands the placeholder "_ACCEPTANCE_VALUES" to the values "first" and "second"
 */
#[AsEventListener(identifier: 'crawler-acceptance/expand-acceptance-values')]
final class ExpandAcceptanceValuesListener
{
    public function __invoke(ModifyParameterValuesEvent $event): void
    {
        if ($event->getPart() !== '_ACCEPTANCE_VALUES') {
            return;
        }

        $event->setValues(['first', 'second']);
    }
}
