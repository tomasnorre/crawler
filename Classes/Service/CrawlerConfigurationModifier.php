<?php

declare(strict_types=1);

namespace AOE\Crawler\Service;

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

use AOE\Crawler\Event\ModifyCrawlerConfigurationsEvent;
use AOE\Crawler\Value\CrawlerConfiguration;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Lets integrators change the crawler configurations of a page.
 *
 * @internal
 */
final class CrawlerConfigurationModifier
{
    public function __construct(
        private readonly EventDispatcher $eventDispatcher,
    ) {
    }

    /**
     * @param array<array-key, CrawlerConfiguration> $configurations
     * @return array<array-key, CrawlerConfiguration>
     */
    public function modify(int $pageUid, array $configurations): array
    {
        $configurations = $this->runDeprecatedHooks($configurations);

        $event = $this->eventDispatcher->dispatch(new ModifyCrawlerConfigurationsEvent($pageUid, $configurations));
        return $event->getConfigurations();
    }

    /**
     * The processUrls hooks get and return the configurations as arrays.
     *
     * @param array<array-key, CrawlerConfiguration> $configurations
     * @return array<array-key, CrawlerConfiguration>
     */
    private function runDeprecatedHooks(array $configurations): array
    {
        $hooks = $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['processUrls'] ?? [];
        if (!is_array($hooks) || $hooks === []) {
            return $configurations;
        }

        trigger_error(
            'The hook $GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'crawler\'][\'processUrls\'] '
            . 'is deprecated since crawler 14.0 and will be removed in crawler 15.0. '
            . 'Use the PSR-14 event ' . ModifyCrawlerConfigurationsEvent::class . ' instead.',
            E_USER_DEPRECATED
        );

        $params = [
            'res' => array_map(
                static fn (CrawlerConfiguration $configuration): array => $configuration->toArray(),
                $configurations
            ),
        ];
        foreach ($hooks as $userFunction) {
            GeneralUtility::callUserFunction($userFunction, $params, $this);
        }
        return array_map(CrawlerConfiguration::fromArray(...), array_filter($params['res'], is_array(...)));
    }
}
