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

use AOE\Crawler\Event\ModifyPageTSconfigEvent;
use AOE\Crawler\Service\PageTSconfigModifier;
use AOE\Crawler\Tests\Unit\DeprecationCollectorTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(PageTSconfigModifier::class)]
class PageTSconfigModifierTest extends UnitTestCase
{
    use DeprecationCollectorTrait;

    private const PAGE_TSCONFIG = [
        'tx_crawler.' => [
            'crawlerCfg.' => [
                'paramSets.' => [],
            ],
        ],
        'mod.' => [],
    ];

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['getPageTSconfigForId']);
        parent::tearDown();
    }

    #[Test]
    public function modifyReturnsThePageTSconfigOfTheEvent(): void
    {
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $eventDispatcher->expects(self::once())->method('dispatch')->willReturnCallback(
            static function (ModifyPageTSconfigEvent $event): ModifyPageTSconfigEvent {
                self::assertSame(5, $event->getPageUid());
                self::assertSame(self::PAGE_TSCONFIG, $event->getPageTSconfig());
                $event->setPageTSconfig([
                    'fromListener' => 5,
                ]);
                return $event;
            }
        );

        self::assertSame([
            'fromListener' => 5,
        ], (new PageTSconfigModifier($eventDispatcher))->modify(5, self::PAGE_TSCONFIG));
    }

    #[Test]
    #[WithoutErrorHandler]
    public function modifyRunsTheDeprecatedHooksBeforeTheEvent(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['getPageTSconfigForId'][] =
            static function (array &$params, PageTSconfigModifier $parentObject): void {
                $params['pageTSConfig']['fromFirstHook'] = $params['pageId'];
            };
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['getPageTSconfigForId'][] =
            static function (array &$params): void {
                $params['pageTSConfig']['fromSecondHook'] = $params['pageTSConfig']['fromFirstHook'] + 1;
            };
        $eventDispatcher = $this->createMock(EventDispatcher::class);
        $eventDispatcher->expects(self::once())->method('dispatch')->willReturnCallback(
            static function (ModifyPageTSconfigEvent $event): ModifyPageTSconfigEvent {
                self::assertSame([
                    ...self::PAGE_TSCONFIG,
                    'fromFirstHook' => 5,
                    'fromSecondHook' => 6,
                ], $event->getPageTSconfig());
                return $event;
            }
        );

        $subject = new PageTSconfigModifier($eventDispatcher);

        $result = [];
        $deprecations = $this->collectDeprecations(static function () use ($subject, &$result): void {
            $result = $subject->modify(5, self::PAGE_TSCONFIG);
        });

        self::assertSame([
            'The hook $GLOBALS[\'TYPO3_CONF_VARS\'][\'EXTCONF\'][\'crawler\'][\'getPageTSconfigForId\'] '
            . 'is deprecated since crawler 14.0 and will be removed in crawler 15.0. '
            . ('Use the PSR-14 event ' . \AOE\Crawler\Event\ModifyPageTSconfigEvent::class . ' instead.'),
        ], $deprecations);
        self::assertSame([
            ...self::PAGE_TSCONFIG,
            'fromFirstHook' => 5,
            'fromSecondHook' => 6,
        ], $result);
    }

    #[Test]
    #[WithoutErrorHandler]
    public function modifyTriggersNoDeprecationForAnEmptyHookList(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['crawler']['getPageTSconfigForId'] = [];
        $eventDispatcher = $this->createStub(EventDispatcher::class);
        $eventDispatcher->method('dispatch')->willReturnArgument(0);
        $subject = new PageTSconfigModifier($eventDispatcher);

        $result = [];
        $deprecations = $this->collectDeprecations(static function () use ($subject, &$result): void {
            $result = $subject->modify(5, self::PAGE_TSCONFIG);
        });

        self::assertSame([], $deprecations);
        self::assertSame(self::PAGE_TSCONFIG, $result);
    }
}
