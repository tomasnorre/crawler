<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Functional\Configuration;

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

use AOE\Crawler\Controller\Backend\BackendModuleCrawlerLogController;
use AOE\Crawler\Controller\Backend\BackendModuleStartCrawlingController;
use AOE\Crawler\Tests\Functional\LanguageServiceTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Event\ShouldUseCachedPageDataIfAvailableEvent;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * The services below are registered by their attributes instead of the Services.yaml.
 */
final class ServiceRegistrationTest extends FunctionalTestCase
{
    use LanguageServiceTestTrait;

    protected array $coreExtensionsToLoad = ['info'];

    protected array $testExtensionsToLoad = ['typo3conf/ext/crawler'];

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function backendControllers(): iterable
    {
        yield 'Start Crawling' => [BackendModuleStartCrawlingController::class];
        yield 'Crawler Log' => [BackendModuleCrawlerLogController::class];
    }

    /**
     * @param class-string $controllerClassName
     */
    #[Test]
    #[DataProvider('backendControllers')]
    public function backendControllerCanBeCreatedTheWayTheBackendRouterCreatesControllers(
        string $controllerClassName
    ): void {
        $this->setupLanguageService();

        // Only controllers tagged as backend controllers are public, and only public services get their
        // constructor arguments from makeInstance()
        self::assertInstanceOf($controllerClassName, GeneralUtility::makeInstance($controllerClassName));
    }

    #[Test]
    public function crawlerRequestsDoNotUseCachedPageData(): void
    {
        $crawlerRequest = (new ServerRequest())->withAttribute('tx_crawler', [
            'url' => 'https://example.com/',
        ]);

        $event = $this->get(EventDispatcherInterface::class)->dispatch(
            new ShouldUseCachedPageDataIfAvailableEvent($crawlerRequest, true)
        );

        self::assertFalse($event->shouldUseCachedPageData());
    }
}
