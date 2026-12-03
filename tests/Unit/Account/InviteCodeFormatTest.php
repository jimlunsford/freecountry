<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Account;

use FreeCountry\Account\EmailAddress;
use FreeCountry\Account\InviteCodes;
use PHPUnit\Framework\TestCase;

final class InviteCodeFormatTest extends TestCase
{
    public function testCodesAreTwelveRandomCharactersInThreeGroups(): void
    {
        $codes = [];
        for ($i = 0; $i < 200; $i++) {
            $code = InviteCodes::generate();
            self::assertMatchesRegularExpression('/\A[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}\z/', $code);
            $codes[$code] = true;
        }

        self::assertCount(200, $codes, 'Codes never repeat in practice.');
    }

    public function testTypingIsForgiving(): void
    {
        self::assertSame('7KQ2M9XD3RTA', InviteCodes::normalize(' 7kq2-m9xd 3rta '));
        self::assertSame(InviteCodes::hash('7KQ2-M9XD-3RTA'), InviteCodes::hash('7kq2m9xd3rta'));
        self::assertSame(InviteCodes::hash('1000-0000-0000'), InviteCodes::hash('IOOO-oooo-OOOO'), 'O, I and L read as 0, 1 and 1.');
        self::assertSame(InviteCodes::hash('1111-1111-1111'), InviteCodes::hash('llll-LLLL-iiii'));
    }

    public function testEmailAddressesCompareIgnoringCapitals(): void
    {
        self::assertSame('player@example.com', EmailAddress::key('  Player@EXAMPLE.com '));
        self::assertNull(EmailAddress::problem('player@example.com'));
        self::assertSame('Enter your email address.', EmailAddress::problem('  '));
        self::assertStringContainsString('does not look like an email', (string) EmailAddress::problem('player@'));
        self::assertStringContainsString('does not look like an email', (string) EmailAddress::problem(str_repeat('a', 250) . '@example.com'));
    }
}
