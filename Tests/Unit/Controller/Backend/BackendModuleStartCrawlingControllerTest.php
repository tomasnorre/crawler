<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Controller\Backend;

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

use AOE\Crawler\Controller\Backend\BackendModuleStartCrawlingController;
use AOE\Crawler\Controller\Backend\Helper\UrlBuilder;
use AOE\Crawler\Controller\Backend\Value\ConfigurationOption;
use AOE\Crawler\Service\PageConfigurationResolver;
use AOE\Crawler\Tests\Unit\FrozenClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Clock\ClockInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Core\Http\ResponseFactory;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\StreamFactory;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(BackendModuleStartCrawlingController::class)]
final class BackendModuleStartCrawlingControllerTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['LANG']);
        parent::tearDown();
    }

    /**
     * The "Scheduled" option of the module: now, at midnight or at 04:00 of today.
     */
    #[DataProvider('scheduledTimeDataProvider')]
    #[Test]
    public function getScheduledTimeUsesTheClock(string $option, string $expected): void
    {
        $subject = $this->createSubjectWithClock(new FrozenClock('2026-11-16 15:30:42'));

        self::assertSame(
            (new \DateTimeImmutable($expected))->getTimestamp(),
            (new \ReflectionMethod($subject, 'getScheduledTime'))->invoke($subject, $option)
        );
    }

    public static function scheduledTimeDataProvider(): iterable
    {
        yield 'now' => ['now', '2026-11-16 15:30:42'];
        yield 'midnight' => ['midnight', '2026-11-16 00:00:00'];
        yield '04:00' => ['04:00', '2026-11-16 04:00:00'];
        yield 'unknown option is now' => ['tomorrow', '2026-11-16 15:30:42'];
    }

    #[Test]
    public function createDownloadResponseReturnsTheUrlsAsTextFileDownload(): void
    {
        $subject = $this->createSubjectWithClock(new FrozenClock('2026-11-16 15:30:42'));

        $response = (new \ReflectionMethod($subject, 'createDownloadResponse'))->invoke($subject, [
            'https://example.com/' => 'https://example.com/',
            'https://example.com/page' => 'https://example.com/page',
        ]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/octet-stream', $response->getHeaderLine('Content-Type'));
        self::assertSame('attachment; filename=CrawlerUrls.txt', $response->getHeaderLine('Content-Disposition'));
        self::assertSame("https://example.com/\r\nhttps://example.com/page", (string) $response->getBody());
    }

    /**
     * Without a selected configuration the module warns and lists no URLs. The select boxes, rendered by
     * Resources/Private/Partials/Backend/CrawlingSelectBoxes.html, show the values of the request.
     */
    #[Test]
    public function assignValuesWarnsAndAssignsTheValuesIfNoConfigurationIsSelected(): void
    {
        $languageService = $this->createStub(LanguageService::class);
        $languageService->method('sL')->willReturnMap([
            ['crawler.messages:labels.noConfigSelected', 'No configuration selected'],
        ]);
        $GLOBALS['LANG'] = $languageService;
        $pageConfigurationResolver = $this->createMock(PageConfigurationResolver::class);
        $pageConfigurationResolver->method('getConfigurationNamesForBranch')->with(5, 2)->willReturn(['default']);
        $logUrl = new Uri('/typo3/module/web/site/crawler/log?id=5');
        $backendUriBuilder = $this->createMock(UriBuilder::class);
        $backendUriBuilder->expects(self::once())->method('buildUriFromRoute')->with('web_site_crawler_log', [
            'id' => 5,
        ])->willReturn($logUrl);
        $actionUrl = new Uri('/typo3/module/web/site/crawler/start');
        $urlBuilder = $this->createStub(UrlBuilder::class);
        $urlBuilder->method('getBackendModuleUrl')->willReturn($actionUrl);
        $flashMessageQueue = $this->createMock(FlashMessageQueue::class);
        $flashMessageQueue->expects(self::once())->method('enqueue')->with(self::callback(
            static fn (FlashMessage $message): bool => $message->getMessage() === 'No configuration selected'
                && $message->getSeverity() === ContextualFeedbackSeverity::WARNING
        ));
        $view = $this->createMock(ViewInterface::class);
        $view->expects(self::once())->method('assignMultiple')->with([
            'currentPageId' => 5,
            'noConfigurationSelected' => true,
            'submitCrawlUrls' => false,
            'amountOfUrls' => 0,
            'configurationOptions' => [new ConfigurationOption('default', false)],
            'crawlingDepth' => 2,
            'scheduledTime' => 'midnight',
            'queueRows' => '',
            'displayActions' => 0,
            'actionUrl' => $actionUrl,
            'logUrl' => $logUrl,
        ]);
        $subject = $this->createSubjectWithClock(new FrozenClock('2026-11-16 15:30:42'));
        \Closure::bind(
            static function (BackendModuleStartCrawlingController $subject) use (
                $pageConfigurationResolver,
                $backendUriBuilder,
                $urlBuilder
            ): void {
                $subject->pageConfigurationResolver = $pageConfigurationResolver;
                $subject->backendUriBuilder = $backendUriBuilder;
                $subject->urlBuilder = $urlBuilder;
                $subject->pageUid = 5;
            },
            null,
            BackendModuleStartCrawlingController::class
        )($subject);
        $moduleTemplate = (new \ReflectionClass(ModuleTemplate::class))->newInstanceWithoutConstructor();
        \Closure::bind(
            static function (ModuleTemplate $moduleTemplate) use ($view, $flashMessageQueue): void {
                $moduleTemplate->view = $view;
                $moduleTemplate->flashMessageQueue = $flashMessageQueue;
            },
            null,
            ModuleTemplate::class
        )($moduleTemplate);
        (new \ReflectionProperty($subject, 'moduleTemplate'))->setValue($subject, $moduleTemplate);
        $request = (new ServerRequest())->withParsedBody([
            'crawlingDepth' => '2',
            'tstamp' => 'midnight',
        ]);

        self::assertNull((new \ReflectionMethod($subject, 'assignValues'))->invoke($subject, $request));
    }

    /**
     * @param array<array-key, mixed> $configurationSelection
     */
    #[DataProvider('configurationSelectionDataProvider')]
    #[Test]
    public function isNoConfigurationSelectedChecksTheSelection(array $configurationSelection, bool $expected): void
    {
        $subject = $this->createSubjectWithClock(new FrozenClock('2026-11-16 15:30:42'));
        (new \ReflectionProperty($subject, 'incomingConfigurationSelection'))->setValue(
            $subject,
            $configurationSelection
        );

        self::assertSame($expected, (new \ReflectionMethod($subject, 'isNoConfigurationSelected'))->invoke($subject));
    }

    public static function configurationSelectionDataProvider(): iterable
    {
        yield 'Nothing selected' => [[], true];
        yield 'Only the empty option selected' => [[''], true];
        yield 'One configuration selected' => [['default'], false];
        yield 'Two configurations selected' => [['default', 'news'], false];
        yield 'The empty option and a configuration selected' => [['', 'default'], false];
    }

    /**
     * Only the configurations the editor selected are marked, compared by their name.
     */
    #[Test]
    public function getConfigurationOptionsMarksTheSelectedConfigurations(): void
    {
        $pageConfigurationResolver = $this->createMock(PageConfigurationResolver::class);
        $pageConfigurationResolver->expects(self::once())
            ->method('getConfigurationNamesForBranch')
            ->with(5, 2)
            ->willReturn(['default', '123', 'news']);
        $subject = $this->createSubjectWithClock(new FrozenClock('2026-11-16 15:30:42'));
        \Closure::bind(
            static function (BackendModuleStartCrawlingController $subject) use ($pageConfigurationResolver): void {
                $subject->pageConfigurationResolver = $pageConfigurationResolver;
                $subject->pageUid = 5;
                $subject->incomingConfigurationSelection = ['123', 'news', 'unknown'];
            },
            null,
            BackendModuleStartCrawlingController::class
        )($subject);

        $configurationOptions = (new \ReflectionMethod($subject, 'getConfigurationOptions'))->invoke($subject, 2);

        self::assertEquals([
            new ConfigurationOption('default', false),
            new ConfigurationOption('123', true),
            new ConfigurationOption('news', true),
        ], $configurationOptions);
    }

    private function createSubjectWithClock(ClockInterface $clock): BackendModuleStartCrawlingController
    {
        $subject = (new \ReflectionClass(BackendModuleStartCrawlingController::class))->newInstanceWithoutConstructor();
        \Closure::bind(
            static function (BackendModuleStartCrawlingController $subject) use ($clock): void {
                $subject->clock = $clock;
                $subject->responseFactory = new ResponseFactory();
                $subject->streamFactory = new StreamFactory();
            },
            null,
            BackendModuleStartCrawlingController::class
        )($subject);

        return $subject;
    }
}
