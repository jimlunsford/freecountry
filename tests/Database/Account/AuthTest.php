<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Account;

use FreeCountry\Account\Auth;
use FreeCountry\Account\Player;
use FreeCountry\Account\RememberTokens;
use FreeCountry\Account\Rules;
use FreeCountry\Http\Cookie;
use FreeCountry\Http\Request;
use FreeCountry\Security\Csrf;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ArraySessionStore;

final class AuthTest extends AccountTestCase
{
    private const COOKIE = '__Host-fc_remember';

    private ArraySessionStore $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->session = new ArraySessionStore();
    }

    public function testLoginStartsAFreshSessionAndRecordsTheLogin(): void
    {
        $player = $this->makePlayer();
        $csrf = new Csrf($this->session);
        $oldToken = $csrf->token();
        $this->session->set('signup', ['email' => 'left over']);

        $auth = $this->auth();
        $auth->login($player, false, $this->request(), $this->now);

        self::assertSame(1, $this->session->regenerated, 'A new session ID at login.');
        self::assertFalse($csrf->isValid($oldToken), 'Forms from before login stop working.');
        self::assertNull($this->session->get('signup'), 'Nothing carries over from before login.');
        self::assertSame($player->id, $this->auth()->player($this->request(), $this->now)?->id);
        self::assertSame([], $auth->cookies(), 'No remember-me cookie unless asked for.');

        $row = $this->db->fetchOne('SELECT last_login_at, last_login_ip FROM players');
        self::assertSame('2026-12-03 15:00:00', $row['last_login_at'] ?? null, 'Stored in UTC.');
        self::assertSame('203.0.113.7', $row['last_login_ip'] ?? null);
    }

    public function testRememberMeSetsAThirtyDayHttpOnlyCookie(): void
    {
        $auth = $this->auth();
        $auth->login($this->makePlayer(), true, $this->request(), $this->now);

        $cookie = $auth->cookies()[0] ?? null;
        self::assertNotNull($cookie);
        self::assertSame(self::COOKIE, $cookie->name);
        self::assertSame(Rules::REMEMBER_LIFETIME_SECONDS, $cookie->maxAge);
        self::assertStringContainsString('; Secure; HttpOnly; SameSite=Lax', $cookie->header());
    }

    public function testTheCookieLogsBackInWhenTheSessionIsGoneAndIsReplaced(): void
    {
        $player = $this->makePlayer();
        $value = (new RememberTokens($this->db))->issue($player->id, $this->now);

        $auth = $this->auth();
        self::assertSame($player->id, $auth->player($this->request($value), $this->now)?->id);
        self::assertSame(1, $this->session->regenerated);

        $cookie = $auth->cookies()[0] ?? null;
        self::assertNotNull($cookie);
        self::assertNotSame($value, $cookie->value, 'Rotated on use.');
        self::assertFalse($cookie->isClear());
    }

    public function testTheCookieIsRenewedOnAVisitAtMostOnceAnHour(): void
    {
        $player = $this->makePlayer();
        $auth = $this->auth();
        $auth->login($player, true, $this->request(), $this->now);
        $value = $auth->cookies()[0]->value ?? '';

        $this->advance(600);
        $soon = $this->auth();
        $soon->player($this->request($value), $this->now);
        self::assertSame([], $soon->cookies(), 'No database write on every page.');

        $this->advance(Rules::REMEMBER_RENEW_SECONDS);
        $later = $this->auth();
        self::assertSame($player->id, $later->player($this->request($value), $this->now)?->id);
        $renewed = $later->cookies()[0] ?? null;
        self::assertNotNull($renewed);
        self::assertNotSame($value, $renewed->value);
        self::assertSame(Rules::REMEMBER_LIFETIME_SECONDS, $renewed->maxAge, 'Thirty more days from this visit.');
    }

    public function testAStolenCookieEndsEverySessionAndToken(): void
    {
        $player = $this->makePlayer();
        $tokens = new RememberTokens($this->db);
        $stolen = $tokens->issue($player->id, $this->now);
        $tokens->issue($player->id, $this->now);

        // The real player uses the token; the thief comes back later with the old copy.
        $real = $this->auth();
        $real->player($this->request($stolen), $this->now);
        $this->advance(Rules::REMEMBER_GRACE_SECONDS + 1);

        $thiefSession = new ArraySessionStore();
        $thief = $this->auth($thiefSession);
        self::assertNull($thief->player($this->request($stolen), $this->now));
        self::assertTrue(($thief->cookies()[0] ?? null)?->isClear() ?? false);

        self::assertSame(0, $this->rows('remember_tokens'));
        self::assertNull($this->auth()->player($this->request(), $this->now), 'The real session ended too: log in again.');
        self::assertStringContainsString('A replaced remember-me token was used again.', (string) file_get_contents($this->logger->path()));
    }

    public function testLogoutEndsThisDeviceOnly(): void
    {
        $player = $this->makePlayer();
        $tokens = new RememberTokens($this->db);
        $otherDevice = $tokens->issue($player->id, $this->now);
        $auth = $this->auth();
        $auth->login($player, true, $this->request(), $this->now);
        $thisDevice = $auth->cookies()[0]->value ?? '';

        $logout = $this->auth();
        $logout->logout($this->request($thisDevice));

        self::assertTrue(($logout->cookies()[0] ?? null)?->isClear() ?? false);
        self::assertNull($this->auth()->player($this->request(), $this->now));
        self::assertNull($this->auth(new ArraySessionStore())->player($this->request($thisDevice), $this->now), 'This device\'s token is gone.');
        self::assertSame($player->id, $this->auth(new ArraySessionStore())->player($this->request($otherDevice), $this->now)?->id);
    }

    public function testEndingEverywhereLogsOutEverySessionAndDevice(): void
    {
        $player = $this->makePlayer();
        $tokens = new RememberTokens($this->db);
        $otherDevice = $tokens->issue($player->id, $this->now);
        $otherSession = new ArraySessionStore();
        $this->auth($otherSession)->login($player, false, $this->request(), $this->now);
        $this->auth()->login($player, false, $this->request(), $this->now);

        $this->auth()->endEverywhere($player->id, $this->request());

        self::assertNull($this->auth()->player($this->request(), $this->now));
        self::assertNull($this->auth($otherSession)->player($this->request(), $this->now), 'Another browser\'s session ends at its next page.');
        self::assertNull($this->auth(new ArraySessionStore())->player($this->request($otherDevice), $this->now));
    }

    public function testAPasswordChangeEndsSessions(): void
    {
        $player = $this->makePlayer();
        $this->auth()->login($player, false, $this->request(), $this->now);

        $this->accounts()->changePassword($player->id, password_hash('another passphrase', PASSWORD_ARGON2ID), $this->now);

        self::assertNull($this->auth()->player($this->request(), $this->now));
    }

    public function testAnUnverifiedPlayerIsNeverLoggedInByCookie(): void
    {
        $player = $this->makePlayer(verified: false);
        $value = (new RememberTokens($this->db))->issue($player->id, $this->now);

        self::assertNull($this->auth()->player($this->request($value), $this->now));
    }

    private function auth(?ArraySessionStore $session = null): Auth
    {
        $session ??= $this->session;

        return new Auth($session, new Csrf($session), $this->players(), new RememberTokens($this->db), $this->logger, true);
    }

    private function request(?string $remember = null): Request
    {
        $cookies = $remember === null ? [] : [Cookie::nameFor(Auth::REMEMBER_COOKIE, true) => $remember];

        return new Request('GET', '/town', [], [], [], $cookies, '203.0.113.7');
    }
}
