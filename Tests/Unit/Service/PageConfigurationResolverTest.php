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

use AOE\Crawler\Domain\Repository\ConfigurationRepository;
use AOE\Crawler\Service\ConfigurationService;
use AOE\Crawler\Service\CrawlerConfigurationModifier;
use AOE\Crawler\Service\PageConfigurationResolver;
use AOE\Crawler\Service\PageSkipReasonResolver;
use AOE\Crawler\Service\PageTSconfigModifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use TYPO3\CMS\Core\EventDispatcher\EventDispatcher;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(PageConfigurationResolver::class)]
class PageConfigurationResolverTest extends UnitTestCase
{
    private const CONFIGURATIONS = [
        'default' => [
            'subCfg' => [
                'key' => 'default',
            ],
        ],
    ];

    #[DataProvider('getConfigurationsForPageRowDataProvider')]
    #[Test]
    public function getConfigurationsForPageRow(
        array $pageRow,
        ?string $pageSkipMessage,
        array $expected,
        ?string $expectedSkipMessage
    ): void {
        $subject = $this->createSubject($pageSkipMessage);
        $subject->method('getConfigurationsForPage')->willReturn(self::CONFIGURATIONS);

        self::assertSame($expected, $subject->getConfigurationsForPageRow($pageRow));
        self::assertSame($expectedSkipMessage, $subject->getSkipReason($pageRow));
    }

    public static function getConfigurationsForPageRowDataProvider(): iterable
    {
        yield 'Page is crawled' => [
            'pageRow' => [
                'uid' => 2001,
            ],
            'pageSkipMessage' => null,
            'expected' => self::CONFIGURATIONS,
            'expectedSkipMessage' => null,
        ];
        yield 'Page uid is a string with an integer value' => [
            'pageRow' => [
                'uid' => '2001',
            ],
            'pageSkipMessage' => null,
            'expected' => self::CONFIGURATIONS,
            'expectedSkipMessage' => null,
        ];
        yield 'Page is skipped' => [
            'pageRow' => [
                'uid' => 2001,
            ],
            'pageSkipMessage' => 'Because page is hidden',
            'expected' => [],
            'expectedSkipMessage' => 'Because page is hidden',
        ];
        yield 'Page uid is not an integer' => [
            'pageRow' => [
                'uid' => 'string',
            ],
            'pageSkipMessage' => null,
            'expected' => [],
            'expectedSkipMessage' => 'PageUid "string" was not an integer',
        ];
        yield 'Page uid is an empty array' => [
            'pageRow' => [
                'uid' => [],
            ],
            'pageSkipMessage' => null,
            'expected' => [],
            'expectedSkipMessage' => 'PageUid "array" was not an integer',
        ];
        yield 'Page row has no uid' => [
            'pageRow' => [],
            'pageSkipMessage' => null,
            'expected' => [],
            'expectedSkipMessage' => "pageRow['uid'] is missing",
        ];
    }

    #[Test]
    public function getConfigurationsForPageRowPassesMountPoint(): void
    {
        $subject = $this->createSubject(null);
        $subject->expects(self::once())
            ->method('getConfigurationsForPage')
            ->with(2001, '5-12')
            ->willReturn(self::CONFIGURATIONS);

        self::assertSame(self::CONFIGURATIONS, $subject->getConfigurationsForPageRow([
            'uid' => 2001,
        ], '5-12'));
    }

    private function createSubject(?string $pageSkipMessage): PageConfigurationResolver&MockObject
    {
        $pageSkipReasonResolver = $this->createStub(PageSkipReasonResolver::class);
        $pageSkipReasonResolver->method('getSkipReason')->willReturn($pageSkipMessage);

        return $this->getMockBuilder(PageConfigurationResolver::class)
            ->setConstructorArgs([
                $pageSkipReasonResolver,
                $this->createStub(ConfigurationService::class),
                $this->createStub(ConfigurationRepository::class),
                new PageTSconfigModifier($this->createStub(EventDispatcher::class)),
                new CrawlerConfigurationModifier($this->createStub(EventDispatcher::class)),
            ])
            ->onlyMethods(['getConfigurationsForPage'])
            ->getMock();
    }
}
