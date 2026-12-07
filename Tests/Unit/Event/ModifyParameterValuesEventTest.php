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

use AOE\Crawler\Event\ModifyParameterValuesEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(ModifyParameterValuesEvent::class)]
class ModifyParameterValuesEventTest extends UnitTestCase
{
    #[Test]
    public function gettersReturnTheValuesOfTheConstructor(): void
    {
        $subject = new ModifyParameterValuesEvent('tx_example', '_MY_PLACEHOLDER', 5, ['_MY_PLACEHOLDER']);

        self::assertSame('tx_example', $subject->getParameterName());
        self::assertSame('_MY_PLACEHOLDER', $subject->getPart());
        self::assertSame(5, $subject->getPageUid());
        self::assertSame(['_MY_PLACEHOLDER'], $subject->getValues());
    }

    #[Test]
    public function setValuesReplacesTheValues(): void
    {
        $subject = new ModifyParameterValuesEvent('tx_example', '_MY_PLACEHOLDER', 5, ['_MY_PLACEHOLDER']);

        $subject->setValues([1, 'two']);

        self::assertSame([1, 'two'], $subject->getValues());
    }
}
