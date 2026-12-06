<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Queue;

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

use AOE\Crawler\Queue\CrawlPriority;
use AOE\Crawler\Queue\CrawlUrlMessageDispatcher;
use AOE\Crawler\Queue\Message\CrawlUrlMessage;
use Doctrine\DBAL\Result;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\QueryRestrictionContainerInterface;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * The sitemap_priority is read from a query builder test double,
 * reading it from the database is covered by the functional test.
 */
#[CoversClass(CrawlUrlMessageDispatcher::class)]
class CrawlUrlMessageDispatcherTest extends UnitTestCase
{
    private ?Envelope $dispatchedEnvelope = null;

    private CrawlUrlMessageDispatcher $subject;

    private MessageBusInterface&MockObject $messageBus;

    private ?PackageManager $originalPackageManager = null;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['messenger']['routing'][CrawlUrlMessage::class] = 'crawler';

        $this->messageBus = $this->createMock(MessageBusInterface::class);
        $this->messageBus->expects(self::once())->method('dispatch')->willReturnCallback(
            fn (object $message, array $stamps): Envelope => $this->dispatchedEnvelope = new Envelope($message, $stamps)
        );
        $this->subject = new CrawlUrlMessageDispatcher($this->messageBus, $this->createStub(ConnectionPool::class));
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['SYS']['messenger']);
        if ($this->originalPackageManager instanceof PackageManager) {
            ExtensionManagementUtility::setPackageManager($this->originalPackageManager);
        }
        parent::tearDown();
    }

    #[Test]
    public function dispatchSendsGivenMessageWithoutDelay(): void
    {
        $message = new CrawlUrlMessage(12, true);

        $this->subject->dispatch($message);

        self::assertNotNull($this->dispatchedEnvelope);
        self::assertSame($message, $this->dispatchedEnvelope->getMessage());
        self::assertNull($this->dispatchedEnvelope->last(DelayStamp::class));
    }

    #[DataProvider('delayDataProvider')]
    #[Test]
    public function dispatchDelaysMessageInMilliseconds(int $delayInSeconds, ?int $expectedDelay): void
    {
        $this->subject->dispatch(new CrawlUrlMessage(12), 0, $delayInSeconds);

        self::assertNotNull($this->dispatchedEnvelope);
        self::assertSame($expectedDelay, $this->dispatchedEnvelope->last(DelayStamp::class)?->getDelay());
    }

    public static function delayDataProvider(): iterable
    {
        yield 'Scheduled in the past' => [-60, null];
        yield 'Scheduled now' => [0, null];
        yield 'Scheduled in one second' => [1, 1_000];
        yield 'Scheduled in one minute' => [60, 60_000];
    }

    #[DataProvider('priorityDataProvider')]
    #[Test]
    public function dispatchSendsMessageToTransportOfPriority(?CrawlPriority $priority, string $expectedTransport): void
    {
        $this->subject->dispatch(new CrawlUrlMessage(12), 0, 0, $priority);

        self::assertNotNull($this->dispatchedEnvelope);
        self::assertSame(
            [$expectedTransport],
            $this->dispatchedEnvelope->last(TransportNamesStamp::class)?->getTransportNames()
        );
    }

    public static function priorityDataProvider(): iterable
    {
        yield 'No priority and no page' => [null, 'crawler'];
        yield 'High' => [CrawlPriority::High, 'crawler_high'];
        yield 'Normal' => [CrawlPriority::Normal, 'crawler'];
        yield 'Low' => [CrawlPriority::Low, 'crawler_low'];
    }

    #[Test]
    public function dispatchSendsMessageToTransportOfPriorityIfRoutingIsGivenAsArray(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['messenger']['routing'][CrawlUrlMessage::class] = ['crawler'];

        $this->subject->dispatch(new CrawlUrlMessage(12), priority: CrawlPriority::Low);

        self::assertNotNull($this->dispatchedEnvelope);
        self::assertSame(
            ['crawler_low'],
            $this->dispatchedEnvelope->last(TransportNamesStamp::class)?->getTransportNames()
        );
    }

    #[DataProvider('changedRoutingDataProvider')]
    #[Test]
    public function dispatchRespectsChangedRouting(string|array|null $routing): void
    {
        if ($routing === null) {
            unset($GLOBALS['TYPO3_CONF_VARS']['SYS']['messenger']['routing'][CrawlUrlMessage::class]);
        } else {
            $GLOBALS['TYPO3_CONF_VARS']['SYS']['messenger']['routing'][CrawlUrlMessage::class] = $routing;
        }

        $this->subject->dispatch(new CrawlUrlMessage(12), priority: CrawlPriority::High);

        self::assertNotNull($this->dispatchedEnvelope);
        self::assertNull($this->dispatchedEnvelope->last(TransportNamesStamp::class));
    }

    public static function changedRoutingDataProvider(): iterable
    {
        yield 'No routing' => [null];
        yield 'Synchronous transport' => ['default'];
        yield 'Other transport' => ['async'];
        yield 'Additional transport' => [['crawler', 'async']];
    }

    #[Test]
    public function dispatchSendsMessageOfPageToNormalTransportIfSeoIsNotLoaded(): void
    {
        $this->setSeoLoaded(false);

        // The sitemap_priority is not looked up, which would fail without a database
        $this->subject->dispatch(new CrawlUrlMessage(12), 5);

        self::assertNotNull($this->dispatchedEnvelope);
        self::assertSame(
            ['crawler'],
            $this->dispatchedEnvelope->last(TransportNamesStamp::class)?->getTransportNames()
        );
    }

    #[DataProvider('pageIdWithoutPageDataProvider')]
    #[Test]
    public function dispatchSendsMessageWithoutPageToNormalTransportIfSeoIsLoaded(?int $pageId): void
    {
        $this->setSeoLoaded(true);

        // The sitemap_priority is not looked up, which would fail without a database
        if ($pageId === null) {
            $this->subject->dispatch(new CrawlUrlMessage(12));
        } else {
            $this->subject->dispatch(new CrawlUrlMessage(12), $pageId);
        }

        self::assertNotNull($this->dispatchedEnvelope);
        self::assertSame(
            ['crawler'],
            $this->dispatchedEnvelope->last(TransportNamesStamp::class)?->getTransportNames()
        );
    }

    public static function pageIdWithoutPageDataProvider(): iterable
    {
        yield 'Default page id' => [null];
        yield 'Page id 0' => [0];
    }

    #[DataProvider('sitemapPriorityDataProvider')]
    #[Test]
    public function dispatchSendsMessageOfPageToTransportOfItsSitemapPriority(
        string|false $sitemapPriority,
        string $expectedTransport
    ): void {
        $this->setSeoLoaded(true);
        $subject = new CrawlUrlMessageDispatcher(
            $this->messageBus,
            $this->createConnectionPoolReturningSitemapPriority(5, $sitemapPriority)
        );

        $subject->dispatch(new CrawlUrlMessage(12), 5);

        self::assertNotNull($this->dispatchedEnvelope);
        self::assertSame(
            [$expectedTransport],
            $this->dispatchedEnvelope->last(TransportNamesStamp::class)?->getTransportNames()
        );
    }

    public static function sitemapPriorityDataProvider(): iterable
    {
        yield 'High priority' => ['0.8', 'crawler_high'];
        yield 'Low priority' => ['0.2', 'crawler_low'];
        yield 'Page not found' => [false, 'crawler'];
    }

    private function createConnectionPoolReturningSitemapPriority(
        int $pageId,
        string|false $sitemapPriority
    ): ConnectionPool {
        $restrictions = $this->createMock(QueryRestrictionContainerInterface::class);
        $restrictions->expects(self::once())->method('removeAll')->willReturnSelf();

        $expressionBuilder = $this->createMock(ExpressionBuilder::class);
        $expressionBuilder->expects(self::once())->method('eq')->with('uid', ':uid')->willReturn('uid = :uid');

        $result = $this->createStub(Result::class);
        $result->method('fetchOne')->willReturn($sitemapPriority);

        $queryBuilder = $this->createMock(QueryBuilder::class);
        $queryBuilder->method('getRestrictions')->willReturn($restrictions);
        $queryBuilder->method('expr')->willReturn($expressionBuilder);
        $queryBuilder->expects(self::once())->method('createNamedParameter')
            ->with($pageId, Connection::PARAM_INT)
            ->willReturn(':uid');
        $queryBuilder->expects(self::once())->method('select')->with('sitemap_priority')->willReturnSelf();
        $queryBuilder->expects(self::once())->method('from')->with('pages')->willReturnSelf();
        $queryBuilder->expects(self::once())->method('where')->with('uid = :uid')->willReturnSelf();
        $queryBuilder->method('executeQuery')->willReturn($result);

        $connectionPool = $this->createMock(ConnectionPool::class);
        $connectionPool->expects(self::once())->method('getQueryBuilderForTable')->with('pages')
            ->willReturn($queryBuilder);
        return $connectionPool;
    }

    private function setSeoLoaded(bool $loaded): void
    {
        $packageManagerProperty = new \ReflectionProperty(ExtensionManagementUtility::class, 'packageManager');
        if ($packageManagerProperty->isInitialized()) {
            $this->originalPackageManager = $packageManagerProperty->getValue();
        }
        $packageManager = $this->createStub(PackageManager::class);
        $packageManager->method('isPackageActive')->willReturnCallback(
            static fn (string $key): bool => $key === 'seo' && $loaded
        );
        ExtensionManagementUtility::setPackageManager($packageManager);
    }
}
