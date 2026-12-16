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
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Psr7\Request;
use Prophecy\PhpUnit\ProphecyTrait;
use Psr\Log\LoggerInterface;
use Psr\Http\Client\NetworkExceptionInterface;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[\PHPUnit\Framework\Attributes\CoversClass(\AOE\Crawler\CrawlStrategy\GuzzleExecutionStrategy::class)]
class GuzzleExecutionStrategyTest extends UnitTestCase
{
    use ProphecyTrait;

    protected bool $resetSingletonInstances = true;

    /**
     * @var GuzzleExecutionStrategy
     */
    protected $guzzleExecutionStrategy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guzzleExecutionStrategy = $this->createPartialMock(GuzzleExecutionStrategy::class, ['getResponse']);

        $response = $this->createPartialMock(Response::class, ['getHeaderLine', 'getStatusCode', 'hasHeader']);
        $response->method('getStatusCode')
            ->willReturn(200);
        $response->method('getHeaderLine')
            ->willReturn(json_encode('Crawler extension for TYPO3'));
        $response->method('hasHeader')
            ->willReturn(true);

        $this->guzzleExecutionStrategy
            ->method('getResponse')
            ->willReturn($response);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function fetchUrlContents(): void
    {
        $crawlerId = sha1('this-is-testing');
        $url = new Uri('https://not-important.tld');

        self::assertStringContainsString(
            'Crawler extension for TYPO3',
            $this->guzzleExecutionStrategy->fetchUrlContents($url, $crawlerId)
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function fetchUrlContentsNoHeader(): void
    {
        $this->guzzleExecutionStrategy = $this->createPartialMock(GuzzleExecutionStrategy::class, ['getResponse']);

        $response = $this->createPartialMock(Response::class, ['getHeaderLine', 'getStatusCode', 'hasHeader']);
        $response->method('getStatusCode')
            ->willReturn(200);
        $response->method('hasHeader')
            ->willReturn(false);

        $this->guzzleExecutionStrategy
            ->method('getResponse')
            ->willReturn($response);

        $crawlerId = sha1('this-is-testing');
        $url = new Uri('https://not-important.tld');

        $response = $this->guzzleExecutionStrategy->fetchUrlContents($url, $crawlerId);
        $this->assertEquals(
            [
                'errorlog' => ['Response has no X-T3Crawler-Meta header'],
                'vars' => [
                    'status' => '200 ',
                ],
            ],
            $response
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function fetchUrlContentThrowsException(): void
    {
        $message = 'Error while opening "https://not-important.tld" - 0 cURL error 6: Could not resolve host: not-important.tld (see https://curl.se/libcurl/c/libcurl-errors.html) for https://not-important.tld';

        $logger = $this->prophesize(LoggerInterface::class);
        $logger->debug($message, [
            'crawlerId' => '2981d019ade833a37995c1b569ef87b6b5af7287',
        ])->shouldBeCalledOnce();

        $crawlerId = sha1('this-is-testing');
        $url = new Uri('https://not-important.tld');
        $guzzleExecutionStrategy = $this->createPartialMock(GuzzleExecutionStrategy::class, []);
        $guzzleExecutionStrategy->setLogger($logger->reveal());

        self::assertStringContainsString(
            'cURL error 6: Could not resolve host: not-important.tld (see https://curl.se/libcurl/c/libcurl-errors.html)',
            $guzzleExecutionStrategy->fetchUrlContents($url, $crawlerId)['errorlog'][0]
        );
    }

    
    #[\PHPUnit\Framework\Attributes\Test]
    public function fetchUrlContentsHandlesNetworkException(): void
    {
        $crawlerId = sha1('this-is-testing');
        $url = new Uri('https://not-important.tld');
        $request = new Request('GET', (string) $url);

        $exception = new class(
            'Connection closed without response',
            $request
        ) extends \RuntimeException implements NetworkExceptionInterface {
            public function __construct(
                string $message,
                private readonly \Psr\Http\Message\RequestInterface $request
            ) {
                parent::__construct($message);
            }

            public function getRequest(): \Psr\Http\Message\RequestInterface
            {
                return $this->request;
            }
        };

        $strategy = $this->createPartialMock(
            GuzzleExecutionStrategy::class,
            ['getResponse']
        );

        $strategy->method('getResponse')
            ->willThrowException($exception);

        $logger = $this->prophesize(LoggerInterface::class);
        $logger->debug(
            'Error while opening "https://not-important.tld" - 0 Connection closed without response',
            ['crawlerId' => $crawlerId]
        )->shouldBeCalledOnce();

        $strategy->setLogger($logger->reveal());

        self::assertSame(
            ['errorlog' => ['0 Connection closed without response']],
            $strategy->fetchUrlContents($url, $crawlerId)
        );
    }


    #[\PHPUnit\Framework\Attributes\Test]
    public function fetchUrlContentsHandlesNetworkException(): void
    {
        $crawlerId = sha1('this-is-testing');
        $url = new Uri('https://not-important.tld');
    
        $exception = $this->createMock(NetworkExceptionInterface::class);
        $exception->method('getCode')->willReturn(0);
        $exception->method('getMessage')
            ->willReturn('Connection closed without response');
    
        $strategy = $this->createPartialMock(
            GuzzleExecutionStrategy::class,
            ['getResponse']
        );
    
        $strategy->method('getResponse')
            ->willThrowException($exception);
    
        $logger = $this->prophesize(LoggerInterface::class);
        $logger->debug(
            'Error while opening "https://not-important.tld" - 0 Connection closed without response',
            ['crawlerId' => $crawlerId]
        )->shouldBeCalledOnce();
    
        $strategy->setLogger($logger->reveal());
    
        self::assertSame(
            ['errorlog' => ['0 Connection closed without response']],
            $strategy->fetchUrlContents($url, $crawlerId)
        );
    }

}
