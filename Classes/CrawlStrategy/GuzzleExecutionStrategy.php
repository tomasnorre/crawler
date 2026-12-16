<?php

declare(strict_types=1);

namespace AOE\Crawler\CrawlStrategy;

/*
 * (c) 2020 AOE GmbH <dev@aoe.com>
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

use AOE\Crawler\CrawlStrategy\Interface\CrawlStrategyInterface;
use AOE\Crawler\Value\CrawlResult;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ResponseException;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UriInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Calls Guzzle / CURL (based on TYPO3 settings) for fetching a URL.
 * @internal since v12.0.0
 *
 * @psalm-api Created by the CrawlStrategyFactory through its service locator
 */
class GuzzleExecutionStrategy implements LoggerAwareInterface, CrawlStrategyInterface
{
    use LoggerAwareTrait;

    public function __construct(
        private readonly RequestFactory $requestFactory
    ) {
    }

    /**
     * Sets up a CURL / Guzzle Request for fetching the request.
     */
    #[\Override]
    public function fetchUrlContents(UriInterface $url, string $crawlerId): CrawlResult
    {
        $reqHeaders = $this->buildRequestHeaders($crawlerId);

        $options = [
            'headers' => $reqHeaders,
            'connect_timeout' => 5.0,
        ];
        if ($url->getUserInfo()) {
            $options['auth'] = explode(':', $url->getUserInfo());
        }
        try {
            $url = (string) $url;
            $response = $this->requestFactory->request($url, 'GET', $options);
            $meta = json_decode($response->getHeaderLine('X-T3Crawler-Meta'), true);
            if (is_array($meta)) {
                return CrawlResult::fromContent($meta);
            }
            return CrawlResult::error('Response has no X-T3Crawler-Meta header', [
                'status' => $response->getStatusCode() . ' ' . $response->getReasonPhrase(),
            ]);
        
        } catch (RequestException $e) {
            $response = null;
        
            if ($e instanceof ResponseException) {
                $response = $e->getResponse();
            } elseif (method_exists($e, 'getResponse')) {
                $response = $e->getResponse();
            }
        
            if ($response instanceof ResponseInterface) {
                $message = $response->getStatusCode()
                    . ' '
                    . $response->getReasonPhrase();
            } else {
                $message = $e->getCode()
                    . ' '
                    . $e->getMessage();
            }

            $this->logger->debug(
                sprintf('Error while opening "%s" - %s', $url, $message),
                [
                    'crawlerId' => $crawlerId,
                ]
            );
            return CrawlResult::error($message);

        } catch (ConnectException $e) {
            $message = $e->getCode() . ' ' . $e->getMessage();

            $this->logger->debug(
                sprintf('Error while opening "%s" - %s', $url, $message),
                [
                    'crawlerId' => $crawlerId,
                ]
            );
            return CrawlResult::error($message);
        } catch (NetworkExceptionInterface $e) {
            $message = $e->getCode() . ' ' . $e->getMessage();

            $this->logger->debug(
                sprintf('Error while opening "%s" - %s', $url, $message),
                [
                    'crawlerId' => $crawlerId,
                ]
            );
            return CrawlResult::error($message);
        }
    }

    /**
     * Builds HTTP request headers.
     */
    private function buildRequestHeaders(string $crawlerId): array
    {
        return [
            'Connection' => 'close',
            'X-T3Crawler' => $crawlerId,
            'User-Agent' => 'TYPO3 crawler',
        ];
    }
}
