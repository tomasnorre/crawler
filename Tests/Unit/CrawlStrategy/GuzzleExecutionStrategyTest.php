<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\CrawlStrategy;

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

use AOE\Crawler\CrawlStrategy\GuzzleExecutionStrategy;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ServerException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use TYPO3\CMS\Core\Http\Request;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(GuzzleExecutionStrategy::class)]
class GuzzleExecutionStrategyTest extends UnitTestCase
{
    #[Test]
    public function fetchUrlContents(): void
    {
        $subject = $this->createSubjectReceiving(new Response('php://temp', 200, [
            'X-T3Crawler-Meta' => json_encode([
                'content' => 'Crawler extension for TYPO3',
                'running' => true,
            ]),
        ]));

        self::assertSame(
            [
                'content' => 'Crawler extension for TYPO3',
                'running' => true,
            ],
            $subject->fetchUrlContents(new Uri('https://not-important.tld'), sha1('this-is-testing'))->getContent()
        );
    }

    #[Test]
    public function fetchUrlContentsTreatsMetaHeaderWithoutArrayAsMissing(): void
    {
        $subject = $this->createSubjectReceiving(new Response('php://temp', 200, [
            'X-T3Crawler-Meta' => '"Crawler extension for TYPO3"',
        ]));

        self::assertSame([
            'errorlog' => ['Response has no X-T3Crawler-Meta header'],
            'vars' => [
                'status' => '200 OK',
            ],
        ], $subject->fetchUrlContents(new Uri('https://not-important.tld'), 'crawler-id')->getContent());
    }

    #[Test]
    public function fetchUrlContentsNoHeader(): void
    {
        // Created without constructor, so the response has no reason phrase
        $response = $this->createPartialMock(Response::class, ['getHeaderLine', 'getStatusCode', 'hasHeader']);
        $response->method('getStatusCode')
            ->willReturn(200);
        $response->method('hasHeader')
            ->willReturn(false);
        $subject = $this->createSubjectReceiving($response);

        self::assertEquals(
            [
                'errorlog' => ['Response has no X-T3Crawler-Meta header'],
                'vars' => [
                    'status' => '200 ',
                ],
            ],
            $subject->fetchUrlContents(new Uri('https://not-important.tld'), sha1('this-is-testing'))->getContent()
        );
    }

    #[Test]
    public function fetchUrlContentThrowsException(): void
    {
        $errorMessage = 'cURL error 6: Could not resolve host: not-important.tld (see https://curl.se/libcurl/c/libcurl-errors.html) for https://not-important.tld';
        $crawlerId = sha1('this-is-testing');

        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects(self::once())->method('request')->with('https://not-important.tld', 'GET', [
            'headers' => [
                'Connection' => 'close',
                'X-T3Crawler' => $crawlerId,
                'User-Agent' => 'TYPO3 crawler',
            ],
            'connect_timeout' => 5.0,
        ])->willThrowException(
            new ConnectException($errorMessage, new Request('https://not-important.tld', 'GET'))
        );

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug')->with(
            'Error while opening "https://not-important.tld" - 0 ' . $errorMessage,
            [
                'crawlerId' => '2981d019ade833a37995c1b569ef87b6b5af7287',
            ]
        );

        $subject = new GuzzleExecutionStrategy($requestFactory);
        $subject->setLogger($logger);

        self::assertSame([
            'errorlog' => ['0 ' . $errorMessage],
        ], $subject->fetchUrlContents(new Uri('https://not-important.tld'), $crawlerId)->getContent());
    }

    #[Test]
    public function fetchUrlContentsRequestsUrlWithCrawlerHeaders(): void
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects(self::once())->method('request')->with('https://example.com/page', 'GET', [
            'headers' => [
                'Connection' => 'close',
                'X-T3Crawler' => 'crawler-id',
                'User-Agent' => 'TYPO3 crawler',
            ],
            'connect_timeout' => 5.0,
        ])->willReturn(new Response('php://temp', 200, [
            'X-T3Crawler-Meta' => '{"vars":{"status":"200 OK"}}',
        ]));
        $subject = new GuzzleExecutionStrategy($requestFactory);

        self::assertSame([
            'vars' => [
                'status' => '200 OK',
            ],
        ], $subject->fetchUrlContents(new Uri('https://example.com/page'), 'crawler-id')->getContent());
    }

    #[Test]
    public function fetchUrlContentsAuthenticatesWithUserInfoOfUrl(): void
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $requestFactory->expects(self::once())->method('request')->with(
            'https://user:secret@example.com/',
            'GET',
            self::callback(static function (array $options): bool {
                self::assertSame(['user', 'secret'], $options['auth']);
                return true;
            })
        )->willReturn(new Response('php://temp', 404, [], 'Not Found'));
        $subject = new GuzzleExecutionStrategy($requestFactory);

        self::assertSame([
            'errorlog' => ['Response has no X-T3Crawler-Meta header'],
            'vars' => [
                'status' => '404 Not Found',
            ],
        ], $subject->fetchUrlContents(new Uri('https://user:secret@example.com/'), 'crawler-id')->getContent());
    }

    #[Test]
    public function fetchUrlContentsReturnsStatusOfErrorResponse(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug')->with(
            'Error while opening "https://example.com/" - 503 Service Unavailable',
            [
                'crawlerId' => 'crawler-id',
            ]
        );
        $subject = $this->createSubjectThrowing(new ServerException(
            'Server error',
            new Request('https://example.com/', 'GET'),
            new Response('php://temp', 503, [], 'Service Unavailable')
        ));
        $subject->setLogger($logger);

        self::assertSame([
            'errorlog' => ['503 Service Unavailable'],
        ], $subject->fetchUrlContents(new Uri('https://example.com/'), 'crawler-id')->getContent());
    }

    #[Test]
    public function fetchUrlContentsReturnsMessageOfRequestExceptionWithoutResponse(): void
    {
        $subject = $this->createSubjectThrowing(
            new RequestException('Too many redirects', new Request('https://example.com/', 'GET'))
        );
        $subject->setLogger($this->createStub(LoggerInterface::class));

        self::assertSame([
            'errorlog' => ['0 Too many redirects'],
        ], $subject->fetchUrlContents(new Uri('https://example.com/'), 'crawler-id')->getContent());
    }

    #[Test]
    public function fetchUrlContentsReturnsCodeAndMessageOfConnectException(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug')->with(
            'Error while opening "https://example.com/" - 0 Connection refused',
            [
                'crawlerId' => 'crawler-id',
            ]
        );
        $subject = $this->createSubjectThrowing(
            new ConnectException('Connection refused', new Request('https://example.com/', 'GET'))
        );
        $subject->setLogger($logger);

        self::assertSame([
            'errorlog' => ['0 Connection refused'],
        ], $subject->fetchUrlContents(new Uri('https://example.com/'), 'crawler-id')->getContent());
    }

    private function createSubjectReceiving(ResponseInterface $response): GuzzleExecutionStrategy
    {
        $requestFactory = $this->createStub(RequestFactory::class);
        $requestFactory->method('request')->willReturn($response);
        return new GuzzleExecutionStrategy($requestFactory);
    }

    
    #[Test]
    public function fetchUrlContentsHandlesNetworkException(): void
    {
        $url = new Uri('https://example.com/');
        $crawlerId = 'crawler-id';

        $exception = new class(
            'Connection closed without response'
        ) extends \RuntimeException implements NetworkExceptionInterface {
            public function getRequest(): \Psr\Http\Message\RequestInterface
            {
                return new Request('https://example.com/', 'GET');
            }
        };

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('debug')->with(
            'Error while opening "https://example.com/" - 0 Connection closed without response',
            ['crawlerId' => $crawlerId]
        );

        $subject = $this->createSubjectThrowing($exception);
        $subject->setLogger($logger);

        self::assertSame([
            'errorlog' => ['0 Connection closed without response'],
        ], $subject->fetchUrlContents($url, $crawlerId)->getContent());
    }

 
    
    private function createSubjectThrowing(\Throwable $exception): GuzzleExecutionStrategy
    {
        $requestFactory = $this->createStub(RequestFactory::class);
        $requestFactory->method('request')->willThrowException($exception);
        return new GuzzleExecutionStrategy($requestFactory);
    }
}
