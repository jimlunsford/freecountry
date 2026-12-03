<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Http;

use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use PHPUnit\Framework\TestCase;

final class ResponseTest extends TestCase
{
    public function testHtmlResponsesSayUtf8(): void
    {
        self::assertSame('text/html; charset=utf-8', Response::html('<p>hi</p>')->header('content-type'));
    }

    public function testRedirectsUseSeeOther(): void
    {
        $response = Response::redirect('/town');

        self::assertSame(303, $response->status);
        self::assertSame('/town', $response->header('Location'));
    }

    public function testHeadersAreImmutableAndCaseInsensitive(): void
    {
        $original = Response::text('ok');
        $changed = $original->withHeader('X-Test', 'one');

        self::assertNull($original->header('x-test'));
        self::assertSame('one', $changed->header('x-test'));
        self::assertArrayHasKey('X-Test', $changed->headers());
    }

    public function testADefaultHeaderNeverReplacesOneAlreadySet(): void
    {
        $response = Response::text('ok')->withHeader('Cache-Control', 'max-age=60');

        self::assertSame('max-age=60', $response->withDefaultHeader('Cache-Control', 'no-store')->header('Cache-Control'));
        self::assertSame('no-store', Response::text('ok')->withDefaultHeader('Cache-Control', 'no-store')->header('Cache-Control'));
    }

    public function testRefusesLineBreaksInHeaders(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Response::redirect("/town\r\nSet-Cookie: stolen=1");
    }

    public function testThePathIgnoresTheQueryAndFragment(): void
    {
        self::assertSame('/styleguide', Request::pathFromUri('/styleguide?check=passed#forms'));
        self::assertSame('/', Request::pathFromUri(''));
        self::assertSame('/town', Request::pathFromUri('town'));
    }

    public function testRequestHeadersIgnoreCase(): void
    {
        $request = new Request('POST', '/', [], [], ['X-CSRF-Token' => 'abc']);

        self::assertSame('abc', $request->header('x-csrf-token'));
        self::assertNull($request->header('X-Missing'));
    }

    public function testOnlyGetAndHeadAreSafe(): void
    {
        self::assertTrue((new Request('GET', '/'))->isSafeMethod());
        self::assertTrue((new Request('HEAD', '/'))->isSafeMethod());
        self::assertFalse((new Request('POST', '/'))->isSafeMethod());
        self::assertFalse((new Request('DELETE', '/'))->isSafeMethod());
    }

    public function testFormValuesMustBeText(): void
    {
        $request = new Request('POST', '/', ['tab' => ['x']], ['name' => 'Jim', 'list' => ['a']]);

        self::assertSame('Jim', $request->postString('name'));
        self::assertNull($request->postString('list'));
        self::assertNull($request->queryString('tab'));
    }
}
