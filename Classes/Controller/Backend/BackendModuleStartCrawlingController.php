<?php

declare(strict_types=1);

namespace AOE\Crawler\Controller\Backend;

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

use AOE\Crawler\Controller\Backend\Helper\BackendModuleUrlBuilder;
use AOE\Crawler\Controller\Backend\Interface\BackendModuleControllerInterface;
use AOE\Crawler\Controller\Backend\Value\ConfigurationOption;
use AOE\Crawler\Controller\Backend\Value\StartCrawlingRequest;
use AOE\Crawler\Domain\Model\Reason;
use AOE\Crawler\Event\InvokeQueueChangeEvent;
use AOE\Crawler\Queue\CrawlRun;
use AOE\Crawler\Service\PageConfigurationResolver;
use AOE\Crawler\Service\PageTreeUrlCollector;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\Exception\RouteNotFoundException;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;

/**
 * @internal since v12.0.0
 *
 * @psalm-api Backend module, registered in Configuration/Backend/Modules.php
 */
#[AsController]
class BackendModuleStartCrawlingController extends AbstractBackendModuleController implements BackendModuleControllerInterface
{
    private const BACKEND_MODULE = 'web_site_crawler_start';
    private const LINE_FEED = 10;
    private const CARRIAGE_RETURN = 13;
    private int $reqMinute = 1000;

    public function __construct(
        private readonly PageTreeUrlCollector $pageTreeUrlCollector,
        private readonly PageConfigurationResolver $pageConfigurationResolver,
        private readonly UriBuilder $backendUriBuilder,
        private readonly ClockInterface $clock,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly BackendModuleUrlBuilder $backendModuleUrlBuilder,
        ModuleTemplateFactory $moduleTemplateFactory,
    ) {
        parent::__construct($moduleTemplateFactory);
    }

    #[\Override]
    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        $startCrawlingRequest = StartCrawlingRequest::fromRequest($request);
        $this->pageUid = $startCrawlingRequest->pageUid;
        $this->moduleTemplate = $this->setupView($request, $this->pageUid);
        $this->moduleTemplate->makeDocHeaderModuleMenu([
            'id' => $this->pageUid,
        ]);

        return $this->assignValues($startCrawlingRequest)
            ?? $this->moduleTemplate->renderResponse('Backend/ShowCrawlerInformation');
    }

    /**
     * Assigns the values to the view, or returns the download response when the URLs were requested as a download.
     */
    private function assignValues(StartCrawlingRequest $startCrawlingRequest): ?ResponseInterface
    {
        $logUrl = $this->backendUriBuilder->buildUriFromRoute('web_site_crawler_log', [
            'id' => $this->pageUid,
        ]);

        $run = new CrawlRun(
            $this->getScheduledTime($startCrawlingRequest->scheduledTime),
            $this->reqMinute,
            submitUrls: $startCrawlingRequest->isCrawlRequested,
            collectDownloadUrls: $startCrawlingRequest->isDownloadRequested,
            configurationSelection: $startCrawlingRequest->configurationSelection,
        );

        $queueRows = '';
        $noConfigurationSelected = !$startCrawlingRequest->isConfigurationSelected();
        if ($noConfigurationSelected) {
            $this->moduleTemplate->addFlashMessage(
                $this->getLanguageService()->sL('crawler.messages:labels.noConfigSelected'),
                severity: ContextualFeedbackSeverity::WARNING
            );
        } else {
            if ($startCrawlingRequest->isCrawlRequested) {
                $reason = new Reason();
                $reason->setReason(Reason::REASON_GUI_SUBMIT);
                $reason->setDetailText(
                    'The user ' . $GLOBALS['BE_USER']->user['username'] . ' added pages to the crawler queue manually'
                );
                $this->eventDispatcher->dispatch(new InvokeQueueChangeEvent($reason));
            }

            $queueRows = $this->pageTreeUrlCollector->collect(
                $this->pageUid,
                $startCrawlingRequest->crawlingDepth,
                $run
            );
        }

        if ($startCrawlingRequest->isDownloadRequested) {
            return $this->createDownloadResponse($run->getDownloadUrls());
        }

        $this->moduleTemplate->assignMultiple([
            'currentPageId' => $this->pageUid,
            'noConfigurationSelected' => $noConfigurationSelected,
            'submitCrawlUrls' => $startCrawlingRequest->isCrawlRequested,
            'amountOfUrls' => $run->countHandledUrls(),
            'configurationOptions' => $this->getConfigurationOptions($startCrawlingRequest),
            'crawlingDepth' => $startCrawlingRequest->crawlingDepth,
            'scheduledTime' => $startCrawlingRequest->scheduledTime,
            'queueRows' => $queueRows,
            'displayActions' => 0,
            'actionUrl' => $this->getActionUrl(),
            'logUrl' => $logUrl,
        ]);

        return null;
    }

    /**
     * The URLs to crawl as a text file download, one URL per line.
     *
     * @param array<string> $downloadUrls
     */
    private function createDownloadResponse(array $downloadUrls): ResponseInterface
    {
        $body = implode(chr(self::CARRIAGE_RETURN) . chr(self::LINE_FEED), $downloadUrls);

        return $this->responseFactory->createResponse()
            ->withHeader('Content-Type', 'application/octet-stream')
            ->withHeader('Content-Disposition', 'attachment; filename=CrawlerUrls.txt')
            ->withBody($this->streamFactory->createStream($body));
    }

    /**
     * The configurations of the page and its subpages down to the crawling depth, for the configuration select box.
     *
     * @return list<ConfigurationOption>
     */
    private function getConfigurationOptions(StartCrawlingRequest $startCrawlingRequest): array
    {
        $configurationNames = $this->pageConfigurationResolver->getConfigurationNamesForBranch(
            $this->pageUid,
            $startCrawlingRequest->crawlingDepth,
        );

        $configurationOptions = [];
        foreach ($configurationNames as $configurationName) {
            $configurationOptions[] = new ConfigurationOption(
                $configurationName,
                in_array($configurationName, $startCrawlingRequest->configurationSelection, true),
            );
        }

        return $configurationOptions;
    }

    private function getScheduledTime(string $time): int
    {
        $now = $this->clock->now();
        $midnight = $now->setTime(0, 0)->getTimestamp();

        return match ($time) {
            'midnight' => $midnight,
            '04:00' => $midnight + 4 * 3600,
            default => $now->getTimestamp(),
        };
    }

    /**
     * @throws RouteNotFoundException
     */
    private function getActionUrl(): UriInterface
    {
        return $this->backendModuleUrlBuilder->buildModuleUrl([], self::BACKEND_MODULE);
    }
}
