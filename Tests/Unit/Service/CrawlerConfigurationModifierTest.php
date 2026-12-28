<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Service;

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
use AOE\Crawler\Service\CrawlerConfigurationModifier;
use AOE\Crawler\Tests\Unit\DeprecationCollectorTrait;
use AOE\Crawler\Value\CrawlerConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(CrawlerConfigurationModifier::class)]
class CrawlerConfigurationModifierTest extends UnitTestCase
{
    use DeprecationCollectorTrait;

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['processUrls']);
        parent::tearDown();
    }

    #[Test]
    public function modifyReturnsTheConfigurationsOfTheEvent(): void
    {
        $configurations = [
            'default' => $this->createConfiguration('default'),
        ];
        $configurationsOfListener = [
            'fromListener' => $this->createConfiguration('fromListener'),
        ];
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $eventDispatcher->expects(self::once())->method('dispatch')->willReturnCallback(
            static function (ModifyCrawlerConfigurationsEvent $event) use (
                $configurations,
                $configurationsOfListener
            ): ModifyCrawlerConfigurationsEvent {
                self::assertSame(5, $event->getPageUid());
                self::assertSame($configurations, $event->getConfigurations());
                $event->setConfigurations($configurationsOfListener);
                return $event;
            }
        );

        $subject = new CrawlerConfigurationModifier($eventDispatcher);

        self::assertSame($configurationsOfListener, $subject->modify(5, $configurations));
    }

    #[Test]
    #[WithoutErrorHandler]
    public function modifyRunsTheDeprecatedHooksBeforeTheEvent(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['processUrls'][] =
            static function (array &$params, CrawlerConfigurationModifier $parentObject): void {
                $params['res']['fromFirstHook'] = [
                    'subCfg' => [
                        'key' => 'fromFirstHook',
                    ],
                    'URLs' => ['?id=5&fromHook=1'],
                ];
            };
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['processUrls'][] =
            static function (array &$params): void {
                $params['res']['fromSecondHook'] = $params['res']['fromFirstHook'];
                $params['res']['notAConfiguration'] = 'ignored';
            };
        $configurationNamesOfEvent = [];
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $eventDispatcher->expects(self::once())->method('dispatch')->willReturnCallback(
            static function (ModifyCrawlerConfigurationsEvent $event) use (
                &$configurationNamesOfEvent
            ): ModifyCrawlerConfigurationsEvent {
                $configurationNamesOfEvent = array_keys($event->getConfigurations());
                return $event;
            }
        );
        $subject = new CrawlerConfigurationModifier($eventDispatcher);

        $result = [];
        $deprecations = $this->collectDeprecations(static function () use ($subject, &$result): void {
            $result = $subject->modify(5, [
                'default' => new CrawlerConfiguration(
                    settings: [
                        'key' => 'default',
                    ],
                    parameters: [
                        'L' => '[0|1]',
                    ],
                    queryStrings: ['?id=5&L=0', '?id=5&L=1'],
                    origin: 'pagets',
                ),
            ]);
        });

        self::assertSame([
            'The hook $GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'crawler\'][\'processUrls\'] '
            . 'is deprecated since crawler 14.0 and will be removed in crawler 15.0. '
            . ('Use the PSR-14 event ' . \AOE\Crawler\Event\ModifyCrawlerConfigurationsEvent::class . ' instead.'),
        ], $deprecations);
        self::assertSame(['default', 'fromFirstHook', 'fromSecondHook'], $configurationNamesOfEvent);
        self::assertSame(['default', 'fromFirstHook', 'fromSecondHook'], array_keys($result));
        self::assertEquals(new CrawlerConfiguration(
            settings: [
                'key' => 'default',
            ],
            parameters: [
                'L' => '[0|1]',
            ],
            queryStrings: ['?id=5&L=0', '?id=5&L=1'],
            origin: 'pagets',
        ), $result['default']);
        self::assertSame('fromFirstHook', $result['fromSecondHook']->getName());
        self::assertSame(['?id=5&fromHook=1'], $result['fromSecondHook']->queryStrings);
    }

    #[Test]
    #[WithoutErrorHandler]
    public function modifyTriggersNoDeprecationForAnEmptyHookList(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['processUrls'] = [];
        $eventDispatcher = $this->createStub(EventDispatcher::class);
        $eventDispatcher->method('dispatch')->willReturnArgument(0);
        $subject = new CrawlerConfigurationModifier($eventDispatcher);
        $configurations = [
            'default' => $this->createConfiguration('default'),
            'other' => $this->createConfiguration('other'),
        ];

        $result = [];
        $deprecations = $this->collectDeprecations(static function () use ($subject, $configurations, &$result): void {
            $result = $subject->modify(5, $configurations);
        });

        self::assertSame([], $deprecations);
        self::assertSame($configurations, $result);
    }

    private function createConfiguration(string $name): CrawlerConfiguration
    {
        return new CrawlerConfiguration([
            'key' => $name,
        ]);
    }
}
