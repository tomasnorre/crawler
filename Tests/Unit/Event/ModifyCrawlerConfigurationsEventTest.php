<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Event;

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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(ModifyCrawlerConfigurationsEvent::class)]
class ModifyCrawlerConfigurationsEventTest extends UnitTestCase
{
    #[Test]
    public function gettersReturnTheValuesOfTheConstructor(): void
    {
        $configurations = [
            'default' => new CrawlerConfiguration([
                'key' => 'default',
            ]),
        ];

        $subject = new ModifyCrawlerConfigurationsEvent(5, $configurations);

        self::assertSame(5, $subject->getPageUid());
        self::assertSame($configurations, $subject->getConfigurations());
    }

    #[Test]
    public function setConfigurationsReplacesTheConfigurations(): void
    {
        $subject = new ModifyCrawlerConfigurationsEvent(5, [
            'default' => new CrawlerConfiguration([
                'key' => 'default',
            ]),
        ]);
        $configurations = [
            'other' => new CrawlerConfiguration([
                'key' => 'other',
            ]),
        ];

        $subject->setConfigurations($configurations);

        self::assertSame($configurations, $subject->getConfigurations());
    }
}
