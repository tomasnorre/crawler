<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Value;

/*
 * (c) 2021 Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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

use AOE\Crawler\Value\QueueRow;
use AOE\Crawler\Value\UrlListEntry;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[\PHPUnit\Framework\Attributes\CoversClass(\AOE\Crawler\Value\QueueRow::class)]
class QueueRowTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    #[\PHPUnit\Framework\Attributes\Test]
    public function constructionDefaultValues(): void
    {
        $queueRow = new QueueRow();
        self::assertEmpty($queueRow->pageTitle);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function constructorSetsAllValues(): void
    {
        $queueRow = new QueueRow(
            pageTitle: 'Page Title',
            pageTitleHTML: '<h1>Title</h1>',
            message: 'This is a message',
            configurationKey: 'default',
            parameterConfig: 'parameter config',
            valuesExpanded: 'values expanded',
            urls: [UrlListEntry::alreadyInRun('https://www.example.com')],
            options: ['User Groups: 1'],
            parameters: 'parameters',
        );

        self::assertSame('Page Title', $queueRow->pageTitle);
        self::assertSame('<h1>Title</h1>', $queueRow->pageTitleHTML);
        self::assertSame('This is a message', $queueRow->message);
        self::assertSame('default', $queueRow->configurationKey);
        self::assertSame('parameter config', $queueRow->parameterConfig);
        self::assertSame('values expanded', $queueRow->valuesExpanded);
        self::assertEquals([UrlListEntry::alreadyInRun('https://www.example.com')], $queueRow->urls);
        self::assertSame(['User Groups: 1'], $queueRow->options);
        self::assertSame('parameters', $queueRow->parameters);
    }
}
