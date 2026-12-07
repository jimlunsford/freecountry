<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\View;

use FreeCountry\View\NetPaths;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NetPathsTest extends TestCase
{
    public function testBuildsTheNetsAddresses(): void
    {
        self::assertSame('/net', NetPaths::net());
        self::assertSame('/net?tab=following', NetPaths::net(true));
        self::assertSame('/net?before=42', NetPaths::net(false, 42));
        self::assertSame('/net?tab=following&before=42', NetPaths::net(true, 42));
        self::assertSame('/net/post/7', NetPaths::post(7));
        self::assertSame('/net/player/3', NetPaths::player(3));
        self::assertSame('/net/player/3?before=9', NetPaths::player(3, 9));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function netPages(): iterable
    {
        yield 'the net' => ['/net'];
        yield 'following' => ['/net?tab=following'];
        yield 'an older page' => ['/net?before=42'];
        yield 'an older following page' => ['/net?tab=following&before=42'];
        yield 'a post' => ['/net/post/7'];
        yield 'a player' => ['/net/player/3'];
        yield 'a player, older' => ['/net/player/3?before=9'];
    }

    #[DataProvider('netPages')]
    public function testAFormGoesBackToAnyOfTheNetsOwnPages(string $path): void
    {
        self::assertSame($path, NetPaths::back($path));
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function elsewhere(): iterable
    {
        yield 'nothing' => [null];
        yield 'empty' => [''];
        yield 'another site' => ['https://example.com/net'];
        yield 'another site, no scheme' => ['//example.com/net'];
        yield 'another page' => ['/town'];
        yield 'a longer path' => ['/network'];
        yield 'a header break' => ["/net\r\nLocation: /x"];
        yield 'a trailing line' => ["/net\n"];
        yield 'a fragment' => ['/net#post-1'];
        yield 'another query' => ['/net?tab=all'];
        yield 'a backslash' => ['/net/post/1\\..'];
        yield 'a dot path' => ['/net/../town'];
        yield 'a huge number' => ['/net/post/1234567890123456789'];
    }

    #[DataProvider('elsewhere')]
    public function testAnythingElseGoesBackToTheNet(?string $value): void
    {
        self::assertSame('/net', NetPaths::back($value));
    }
}
