<?php

declare(strict_types=1);

namespace AOE\Crawler\Tests\Unit\Controller\Backend\Value;

/*
 * (c) 2025 Tomas Norre Mikkelsen <tomasnorre@gmail.com>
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

use AOE\Crawler\Controller\Backend\Value\TypedRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

#[CoversClass(TypedRequest::class)]
final class TypedRequestTest extends UnitTestCase
{
    protected bool $resetSingletonInstances = true;

    #[Test]
    public function getIntFromParsedBody(): void
    {
        $value = random_int(1, 100);
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withParsedBody([
            'value' => $value,
        ]);
        $this->assertSame($value, (new TypedRequest($serverRequest))->getInt('value'));
    }

    #[Test]
    public function getIntFromQueryParams(): void
    {
        $value = random_int(1, 100);
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withQueryParams([
            'value' => $value,
        ]);
        $this->assertSame($value, (new TypedRequest($serverRequest))->getInt('value'));
    }

    #[Test]
    public function getIntFromQueryParamsIntAsStringValue(): void
    {
        $value = '1000';
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withQueryParams([
            'value' => $value,
        ]);
        $this->assertSame(1000, (new TypedRequest($serverRequest))->getInt('value'));
    }

    #[Test]
    public function getIntWithBothParsedBodyAndQueryParams(): void
    {
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withParsedBody([
            'value' => 2000,
        ]);
        $serverRequest = $serverRequest->withQueryParams([
            'value' => 1000,
        ]);
        $this->assertSame(2000, (new TypedRequest($serverRequest))->getInt('value'));
    }

    #[Test]
    public function getIntReturnDefault(): void
    {
        $serverRequest = new ServerRequest();
        $this->assertSame(0, (new TypedRequest($serverRequest))->getInt('value'));
    }

    #[Test]
    public function getBoolFromParsedBody(): void
    {
        $value = true;
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withParsedBody([
            'value' => $value,
        ]);
        $this->assertTrue((new TypedRequest($serverRequest))->getBool('value'));
    }

    #[Test]
    public function getBoolFromQueryParams(): void
    {
        $value = true;
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withQueryParams([
            'value' => $value,
        ]);
        $this->assertTrue((new TypedRequest($serverRequest))->getBool('value'));
    }

    #[Test]
    public function getBoolWithBothParsedBodyAndQueryParams(): void
    {
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withParsedBody([
            'value' => true,
        ]);
        $serverRequest = $serverRequest->withQueryParams([
            'value' => false,
        ]);
        $this->assertTrue((new TypedRequest($serverRequest))->getBool('value'));
    }

    #[Test]
    public function getBoolFromQueryParamsExpectFalse(): void
    {
        $value = false;
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withQueryParams([
            'value' => $value,
        ]);
        $this->assertFalse((new TypedRequest($serverRequest))->getBool('value'));
    }

    #[Test]
    public function getBoolReturnDefault(): void
    {
        $serverRequest = new ServerRequest();
        $this->assertFalse((new TypedRequest($serverRequest))->getBool('value'));
    }

    #[Test]
    public function getBoolFromQueryParamsReturnTrueWithCrawl(): void
    {
        $value = '_crawl';
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withQueryParams([
            'value' => $value,
        ]);
        $this->assertSame(true, (new TypedRequest($serverRequest))->getBool('value'));
    }
    #[Test]
    public function getBoolFromQueryParamsReturnTrueWithDownload(): void
    {
        $value = '_download';
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withQueryParams([
            'value' => $value,
        ]);
        $this->assertSame(true, (new TypedRequest($serverRequest))->getBool('value'));
    }

    #[Test]
    public function getStringFromParsedBody(): void
    {
        $value = substr(str_shuffle(md5(microtime())), 0, 10);
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withParsedBody([
            'value' => $value,
        ]);
        $this->assertSame($value, (new TypedRequest($serverRequest))->getString('value'));
    }

    #[Test]
    public function getStringFromQueryParams(): void
    {
        $value = substr(str_shuffle(md5(microtime())), 0, 10);
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withQueryParams([
            'value' => $value,
        ]);
        $this->assertSame($value, (new TypedRequest($serverRequest))->getString('value'));
    }

    #[Test]
    public function getStringWithBothParsedBodyAndQueryParams(): void
    {
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withParsedBody([
            'value' => 'parsedBody',
        ]);
        $serverRequest = $serverRequest->withQueryParams([
            'value' => 'queryParams',
        ]);
        $this->assertSame('parsedBody', (new TypedRequest($serverRequest))->getString('value'));
    }

    #[Test]
    public function getStringStringAsIntValue(): void
    {
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withQueryParams([
            'value' => 1001,
        ]);
        $this->assertSame('1001', (new TypedRequest($serverRequest))->getString('value'));
    }

    #[Test]
    public function getStringReturnDefault(): void
    {
        $serverRequest = new ServerRequest();
        $this->assertEmpty((new TypedRequest($serverRequest))->getString('value'));
    }

    #[Test]
    public function getArrayFromParsedBody(): void
    {
        $value = [
            'int' => 123,
            'bool' => true,
            'string' => 'hello world',
        ];
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withParsedBody([
            'value' => $value,
        ]);
        $this->assertSame($value, (new TypedRequest($serverRequest))->getArray('value'));
    }

    #[Test]
    public function getArrayFromQueryParams(): void
    {
        $value = [
            'int' => 123,
            'bool' => true,
            'string' => 'hello world',
        ];
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withQueryParams([
            'value' => $value,
        ]);
        $this->assertSame($value, (new TypedRequest($serverRequest))->getArray('value'));
    }

    #[Test]
    public function getArrayWithBothParsedBodyAndQueryParams(): void
    {
        $parsedBody = [
            'int' => 123,
            'bool' => true,
            'string' => 'parsedBody',
        ];
        $queryParams = [
            'int' => 321,
            'bool' => false,
            'string' => 'queryParams',
        ];
        $serverRequest = new ServerRequest();
        $serverRequest = $serverRequest->withParsedBody([
            'value' => $parsedBody,
        ]);
        $serverRequest = $serverRequest->withQueryParams([
            'value' => $queryParams,
        ]);
        $this->assertSame($parsedBody, (new TypedRequest($serverRequest))->getArray('value'));
    }

    #[Test]
    public function getArrayReturnDefault(): void
    {
        $serverRequest = new ServerRequest();
        $this->assertEmpty((new TypedRequest($serverRequest))->getArray('value'));
    }

    #[Test]
    public function getIntReturnsGivenDefault(): void
    {
        self::assertSame(30, (new TypedRequest(new ServerRequest()))->getInt('value', 30));
    }

    #[Test]
    public function getIntReturnsDefaultForArrayValue(): void
    {
        $serverRequest = (new ServerRequest())->withQueryParams([
            'value' => ['5'],
        ]);

        self::assertSame(30, (new TypedRequest($serverRequest))->getInt('value', 30));
    }

    #[Test]
    public function getIntReturnsDefaultForNonNumericValue(): void
    {
        $serverRequest = (new ServerRequest())->withQueryParams([
            'value' => '12abc',
        ]);

        self::assertSame(30, (new TypedRequest($serverRequest))->getInt('value', 30));
    }

    #[Test]
    public function getStringReturnsDefaultForArrayValue(): void
    {
        $serverRequest = (new ServerRequest())->withQueryParams([
            'value' => ['5'],
        ]);

        self::assertSame('fallback', (new TypedRequest($serverRequest))->getString('value', 'fallback'));
    }

    #[Test]
    public function getValueFallsBackToQueryParamsIfParsedBodyHasNoValue(): void
    {
        $serverRequest = (new ServerRequest())
            ->withParsedBody([
                'other' => 'parsedBody',
                'value' => null,
            ])
            ->withQueryParams([
                'value' => 'queryParams',
            ]);

        self::assertSame('queryParams', (new TypedRequest($serverRequest))->getString('value'));
    }

    #[Test]
    public function getValueUsesQueryParamsIfParsedBodyIsNoArray(): void
    {
        $serverRequest = (new ServerRequest())
            ->withParsedBody(new \stdClass())
            ->withQueryParams([
                'value' => '7',
            ]);

        self::assertSame(7, (new TypedRequest($serverRequest))->getInt('value'));
    }

    #[Test]
    public function getArrayDecodesJsonString(): void
    {
        $serverRequest = (new ServerRequest())->withQueryParams([
            'value' => '{"int":123,"string":"hello world"}',
        ]);

        self::assertSame([
            'int' => 123,
            'string' => 'hello world',
        ], (new TypedRequest($serverRequest))->getArray('value'));
    }

    #[Test]
    public function getArrayReturnsEmptyArrayForInvalidJson(): void
    {
        $serverRequest = (new ServerRequest())->withQueryParams([
            'value' => 'no json',
        ]);

        self::assertSame([], (new TypedRequest($serverRequest))->getArray('value'));
    }

    #[Test]
    public function getArrayReturnsEmptyArrayForScalarValue(): void
    {
        $serverRequest = (new ServerRequest())->withQueryParams([
            'value' => 5,
        ]);

        self::assertSame([], (new TypedRequest($serverRequest))->getArray('value'));
    }
}
