<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Controller\Backend;

/*
 * (c) 2022-     Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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
use AOE\Crawler\Event\InvokeQueueChangeEvent;
use AOE\Crawler\Event\QueueChangeReason;
use AOE\Crawler\Tests\Functional\BackendRequestTestTrait;
use AOE\Crawler\Tests\Functional\LanguageServiceTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\EventDispatcher\ListenerProvider;
use TYPO3\CMS\Core\Tests\Functional\SiteHandling\SiteBasedTestTrait;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

#[CoversClass(BackendModuleStartCrawlingController::class)]
final class BackendModuleStartCrawlingControllerTest extends FunctionalTestCase
{
    use BackendRequestTestTrait;
    use LanguageServiceTestTrait;
    use SiteBasedTestTrait;

    /**
     * @noRector \Rector\DeadCode\Rector\ClassConst\RemoveUnusedClassConstantRector
     */
    protected const LANGUAGE_PRESETS = [
        'EN' => [
            'id' => 0,
            'title' => 'English',
            'locale' => 'en_US.UTF8',
            'iso' => 'en',
            'hrefLang' => 'en-US',
            'direction' => '',
        ],
    ];

    protected array $coreExtensionsToLoad = ['info', 'seo'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/be_users.csv');
        $this->setupBackendRequest();
        $this->setupBackendUser(2);
        $this->setupLanguageService();
        $this->importCSVDataSet(__DIR__ . '/../../Service/Fixtures/pages_with_mount_points.csv');
        $this->writeSiteConfiguration(
            'acme-com',
            $this->buildSiteConfiguration(1, 'https://acme.com/'),
            [$this->buildDefaultLanguageConfiguration('EN', 'https://acme.com/')]
        );
    }

    /**
     * The download returns before the module is rendered, so the controller can be called without a module
     */
    #[Test]
    public function handleRequestReturnsTheUrlsOfTheSelectedConfigurationAsDownload(): void
    {
        $response = $this->get(BackendModuleStartCrawlingController::class)->handleRequest(
            $this->createStartCrawlingRequest([
                'configurationSelection' => ['default'],
                'crawlingDepth' => '1',
                '_download' => '1',
            ])
        );

        self::assertSame('attachment; filename=CrawlerUrls.txt', $response->getHeaderLine('Content-Disposition'));
        self::assertSame(
            implode("\r\n", [
                'https://acme.com/',
                'https://acme.com/mounted',
                'https://acme.com/mount-point/subpage',
                'https://acme.com/mount-point',
                'https://acme.com/mount-point-overlay/subpage',
                'https://acme.com/mount-point-overlay/',
            ]),
            (string) $response->getBody()
        );
    }

    #[Test]
    public function handleRequestDownloadsNoUrlsWithoutSelectedConfiguration(): void
    {
        $response = $this->get(BackendModuleStartCrawlingController::class)->handleRequest(
            $this->createStartCrawlingRequest([
                'crawlingDepth' => '1',
                '_download' => '1',
            ])
        );

        self::assertSame('attachment; filename=CrawlerUrls.txt', $response->getHeaderLine('Content-Disposition'));
        self::assertSame('', (string) $response->getBody());
    }

    #[Test]
    public function handleRequestDispatchesInvokeQueueChangeEventWhenUrlsAreCrawled(): void
    {
        $dispatchedEvents = [];
        $this->getContainer()->set(
            'crawler.test.invoke-queue-change-listener',
            static function (InvokeQueueChangeEvent $event) use (&$dispatchedEvents): void {
                $dispatchedEvents[] = $event;
            }
        );
        $this->get(ListenerProvider::class)->addListener(
            InvokeQueueChangeEvent::class,
            'crawler.test.invoke-queue-change-listener'
        );

        // With a download, the controller returns before the module is rendered
        $this->get(BackendModuleStartCrawlingController::class)->handleRequest(
            $this->createStartCrawlingRequest([
                'configurationSelection' => ['default'],
                'crawlingDepth' => '0',
                '_crawl' => '1',
                '_download' => '1',
            ])
        );

        self::assertEquals(
            [new InvokeQueueChangeEvent(
                QueueChangeReason::BackendModule,
                'The user admin added pages to the crawler queue manually'
            )],
            $dispatchedEvents
        );
    }

    /**
     * @param array<string, mixed> $parsedBody
     */
    private function createStartCrawlingRequest(array $parsedBody): ServerRequestInterface
    {
        /** @var ServerRequestInterface $backendRequest */
        $backendRequest = $GLOBALS['TYPO3_REQUEST'];

        return $backendRequest
            ->withQueryParams([
                'id' => '1',
            ])
            ->withParsedBody($parsedBody);
    }
}
