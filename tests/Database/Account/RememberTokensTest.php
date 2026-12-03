<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Account;

use FreeCountry\Account\RememberResult;
use FreeCountry\Account\RememberTokens;
use FreeCountry\Account\Rules;
use FreeCountry\Tests\Support\AccountTestCase;

final class RememberTokensTest extends AccountTestCase
{
    public function testEachUseReplacesTheToken(): void
    {
        $player = $this->makePlayer();
        $tokens = new RememberTokens($this->db);
        $first = $tokens->issue($player->id, $this->now);

        $result = $tokens->use($first, $this->now);

        self::assertSame(RememberResult::VALID, $result->status);
        self::assertSame($player->id, $result->playerId);
        self::assertNotNull($result->newValue);
        self::assertNotSame($first, $result->newValue);
        self::assertSame(RememberResult::VALID, $tokens->use($result->newValue, $this->now)->status);
    }

    public function testOnlyAHashOfTheValidatorIsStored(): void
    {
        $value = (new RememberTokens($this->db))->issue($this->makePlayer()->id, $this->now);
        [$selector, $validator] = explode(':', $value);

        $row = $this->db->fetchOne('SELECT selector, validator_hash FROM remember_tokens');
        self::assertSame($selector, $row['selector'] ?? null);
        self::assertSame(hash('sha256', $validator), $row['validator_hash'] ?? null);
    }

    public function testATokenLastsThirtyDaysFromItsLastUse(): void
    {
        $player = $this->makePlayer();
        $tokens = new RememberTokens($this->db);
        $value = $tokens->issue($player->id, $this->now);

        $this->advance(Rules::REMEMBER_LIFETIME_SECONDS - 60);
        $renewed = $tokens->use($value, $this->now)->newValue;
        self::assertNotNull($renewed);

        $this->advance(Rules::REMEMBER_LIFETIME_SECONDS - 60);
        self::assertSame(RememberResult::VALID, $tokens->use($renewed, $this->now)->status, 'Renewed on the visit, so it lives on.');
    }

    public function testAnExpiredTokenIsRefusedAndDeleted(): void
    {
        $tokens = new RememberTokens($this->db);
        $value = $tokens->issue($this->makePlayer()->id, $this->now);

        $this->advance(Rules::REMEMBER_LIFETIME_SECONDS);

        self::assertSame(RememberResult::INVALID, $tokens->use($value, $this->now)->status);
        self::assertSame(0, $this->rows('remember_tokens'));
    }

    public function testAWrongValidatorOrJunkIsRefused(): void
    {
        $tokens = new RememberTokens($this->db);
        $value = $tokens->issue($this->makePlayer()->id, $this->now);
        [$selector] = explode(':', $value);

        self::assertSame(RememberResult::INVALID, $tokens->use($selector . ':' . str_repeat('0', 64), $this->now)->status);
        self::assertSame(RememberResult::INVALID, $tokens->use('junk', $this->now)->status);
        self::assertSame(RememberResult::INVALID, $tokens->use('', $this->now)->status);
        self::assertSame(RememberResult::VALID, $tokens->use($value, $this->now)->status, 'A bad guess does not burn the real token.');
    }

    public function testTwoPagesOpenedAtOnceBothGetIn(): void
    {
        $tokens = new RememberTokens($this->db);
        $value = $tokens->issue($this->makePlayer()->id, $this->now);

        self::assertSame(RememberResult::VALID, $tokens->use($value, $this->now)->status);
        $this->advance(Rules::REMEMBER_GRACE_SECONDS);
        self::assertSame(RememberResult::GRACE, $tokens->use($value, $this->now)->status);
    }

    public function testAnOldTokenComingBackMeansTheftAndEndsEveryToken(): void
    {
        $player = $this->makePlayer();
        $other = $this->makePlayer('bea@example.com', name: 'Bea');
        $tokens = new RememberTokens($this->db);
        $stolen = $tokens->issue($player->id, $this->now);
        $tokens->issue($player->id, $this->now);
        $bea = $tokens->issue($other->id, $this->now);

        $tokens->use($stolen, $this->now);
        $this->advance(Rules::REMEMBER_GRACE_SECONDS + 1);
        $result = $tokens->use($stolen, $this->now);

        self::assertSame(RememberResult::STOLEN, $result->status);
        self::assertSame($player->id, $result->playerId);
        self::assertSame(1, $this->rows('remember_tokens'), 'Every token of that player is gone, other players keep theirs.');
        self::assertSame(RememberResult::VALID, $tokens->use($bea, $this->now)->status);
    }

    public function testRevokeEndsOneDeviceOnlyForItsOwnPlayer(): void
    {
        $player = $this->makePlayer();
        $other = $this->makePlayer('bea@example.com', name: 'Bea');
        $tokens = new RememberTokens($this->db);
        $value = $tokens->issue($player->id, $this->now);
        $tokens->issue($player->id, $this->now);

        $tokens->revoke($value, $other->id);
        self::assertSame(2, $this->rows('remember_tokens'), 'Someone else\'s session can\'t end it.');

        $tokens->revoke($value, $player->id);
        self::assertSame(1, $this->rows('remember_tokens'));
        self::assertSame(RememberResult::INVALID, $tokens->use($value, $this->now)->status);
    }
}
