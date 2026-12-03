<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Security;

use FreeCountry\Security\Csrf;
use FreeCountry\Tests\Support\ArraySessionStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    public function testATokenIsValidForItsOwnSession(): void
    {
        $csrf = new Csrf(new ArraySessionStore());

        self::assertTrue($csrf->isValid($csrf->token()));
    }

    public function testEveryPrintedTokenLooksDifferentButAllWork(): void
    {
        $csrf = new Csrf(new ArraySessionStore());

        $first = $csrf->token();
        $second = $csrf->token();

        self::assertNotSame($first, $second, 'Tokens are masked per print, so they never repeat.');
        self::assertTrue($csrf->isValid($first));
        self::assertTrue($csrf->isValid($second));
    }

    public function testTokensLookLikeHex(): void
    {
        self::assertMatchesRegularExpression('/\A[0-9a-f]{128}\z/', (new Csrf(new ArraySessionStore()))->token());
    }

    public function testATokenFromAnotherSessionFails(): void
    {
        $mine = new Csrf(new ArraySessionStore());
        $theirs = new Csrf(new ArraySessionStore());
        $mine->token();

        self::assertFalse($mine->isValid($theirs->token()));
    }

    public function testNothingIsValidBeforeASessionHasATokenSecret(): void
    {
        $fresh = new Csrf(new ArraySessionStore());

        self::assertFalse($fresh->isValid(str_repeat('a', 128)));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function malformedTokens(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'a number' => [12345];
        yield 'an array' => [['token']];
        yield 'too short' => ['abc123'];
        yield 'too long' => [str_repeat('a', 130)];
        yield 'not hex' => [str_repeat('z', 128)];
        yield 'upper case' => [str_repeat('A', 128)];
    }

    #[DataProvider('malformedTokens')]
    public function testMalformedTokensFail(mixed $token): void
    {
        $csrf = new Csrf(new ArraySessionStore());
        $csrf->token();

        self::assertFalse($csrf->isValid($token));
    }

    public function testATamperedTokenFails(): void
    {
        $csrf = new Csrf(new ArraySessionStore());
        $token = $csrf->token();
        $last = $token[127] === '0' ? '1' : '0';

        self::assertFalse($csrf->isValid(substr($token, 0, 127) . $last));
    }

    public function testRotatingTheSecretRetiresOldTokens(): void
    {
        $csrf = new Csrf(new ArraySessionStore());
        $old = $csrf->token();

        $csrf->rotate();

        self::assertFalse($csrf->isValid($old));
        self::assertTrue($csrf->isValid($csrf->token()));
    }

    public function testTheSessionHoldsOnlyTheSecret(): void
    {
        $session = new ArraySessionStore();
        (new Csrf($session))->token();

        self::assertSame(['csrf_secret'], array_keys($session->data));
    }

    public function testTheFieldIsAHiddenInputWithAWorkingToken(): void
    {
        $csrf = new Csrf(new ArraySessionStore());

        $field = $csrf->field();

        self::assertMatchesRegularExpression('/\A<input type="hidden" name="_csrf" value="[0-9a-f]{128}">\z/', $field);
        self::assertSame(1, preg_match('/value="([0-9a-f]+)"/', $field, $match));
        self::assertTrue($csrf->isValid($match[1]));
    }
}
