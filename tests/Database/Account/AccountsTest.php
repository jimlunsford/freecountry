<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Account;

use FreeCountry\Account\Accounts;
use FreeCountry\Account\Background;
use FreeCountry\Account\InviteCodes;
use FreeCountry\Account\LoginResult;
use FreeCountry\Account\PasswordPolicy;
use FreeCountry\Account\RememberTokens;
use FreeCountry\Account\Rules;
use FreeCountry\Tests\Support\AccountTestCase;

final class AccountsTest extends AccountTestCase
{
    private const IP = '203.0.113.7';

    // Sign-up ------------------------------------------------------------------------------

    public function testRegisteringMakesAnUnverifiedAccountSpendsTheCodeAndSendsALink(): void
    {
        $code = $this->invite();

        self::assertSame(Accounts::REGISTERED, $this->register($code, 'Ash@Example.com', 'Ash'));

        $player = $this->players()->findByEmail('ash@example.com');
        self::assertNotNull($player);
        self::assertSame('Ash', $player->name);
        self::assertSame(Background::Nurse, $player->background);
        self::assertFalse($player->emailVerified);
        self::assertSame(['used'], array_column((new InviteCodes($this->db))->all($this->now), 'status'));

        $emails = $this->sentEmails();
        self::assertCount(1, $emails);
        self::assertSame('Ash@Example.com', $emails[0]['to']);
        self::assertSame('Confirm your email for Free Country', $emails[0]['subject']);
        self::assertSame(1, $this->rows('rate_limits'), 'The first email counts toward the resend limit.');
    }

    public function testOnlyTheMonthAndYearOfBirthAreStored(): void
    {
        $this->register($this->invite(), 'ash@example.com', 'Ash');

        $row = $this->db->fetchOne('SELECT * FROM players');
        self::assertNotNull($row);
        self::assertSame(4, $row['birth_month']);
        self::assertSame(2001, $row['birth_year']);
        foreach (array_keys($row) as $column) {
            self::assertStringNotContainsString('day', $column);
            self::assertStringNotContainsString('birth_date', $column);
        }
    }

    public function testATakenEmailGetsTheSameAnswerAndTheOwnerGetsANote(): void
    {
        $this->makePlayer('ash@example.com');
        $code = $this->invite();

        $outcome = $this->register($code, ' ASH@example.COM ', 'Somebody');

        self::assertSame(Accounts::EMAIL_TAKEN, $outcome, 'The controller shows the same "check your email" page for this.');
        self::assertSame(1, $this->rows('players'), 'No second account.');
        self::assertSame(['unused'], array_column((new InviteCodes($this->db))->all($this->now), 'status'), 'The invite is not spent.');

        $emails = $this->sentEmails();
        self::assertCount(1, $emails);
        self::assertSame('ash@example.com', $emails[0]['to'], 'The note goes to the address on the account.');
        self::assertSame('You already have a Free Country account', $emails[0]['subject']);
        self::assertStringContainsString('https://dev.example.test/login', $emails[0]['text']);
        self::assertStringContainsString('https://dev.example.test/forgot', $emails[0]['text']);
    }

    public function testTheAccountExistsNoteCannotFloodAnInbox(): void
    {
        $this->makePlayer('ash@example.com');

        for ($i = 0; $i < 6; $i++) {
            $this->register($this->invite(), 'ash@example.com', 'Somebody');
        }

        self::assertCount(Rules::ACCOUNT_NOTE_PER_EMAIL[0], $this->sentEmails());
    }

    public function testATakenNameSendsThePlayerBackToPickAnother(): void
    {
        $this->makePlayer('ash@example.com', name: 'Ash');

        self::assertSame(Accounts::NAME_TAKEN, $this->register($this->invite(), 'bea@example.com', 'ASH'));
        self::assertSame(1, $this->rows('players'));
        self::assertSame([], $this->sentEmails());
    }

    public function testAUsedOrExpiredInviteMakesNoAccount(): void
    {
        $code = $this->invite();
        self::assertSame(Accounts::REGISTERED, $this->register($code, 'ash@example.com', 'Ash'));

        self::assertSame(Accounts::INVITE_GONE, $this->register($code, 'bea@example.com', 'Bea'));
        self::assertNull($this->players()->findByEmail('bea@example.com'), 'The new account was rolled back.');

        $old = $this->invite();
        $this->advance(Rules::INVITE_LIFETIME_SECONDS);
        self::assertSame(Accounts::INVITE_GONE, $this->register($old, 'cal@example.com', 'Cal'));
        self::assertSame(1, $this->rows('players'));
    }

    public function testWrongInviteCodesSlowANetworkDown(): void
    {
        $accounts = $this->accounts();

        for ($i = 0; $i < Rules::INVITE_FAILURES_PER_NETWORK[0]; $i++) {
            self::assertStringContainsString('doesn\'t exist', (string) $accounts->checkInvite('AAAA-BBBB-CCCC', self::IP, $this->now)['problem']);
        }

        $good = $this->invite();
        self::assertStringContainsString('Too many wrong codes', (string) $accounts->checkInvite($good, self::IP, $this->now)['problem']);
        self::assertNull($accounts->checkInvite($good, '198.51.100.1', $this->now)['problem'], 'Other networks are fine.');

        $this->advance(Rules::INVITE_FAILURES_PER_NETWORK[1]);
        self::assertNull($accounts->checkInvite($good, self::IP, $this->now)['problem']);
    }

    // Verification -------------------------------------------------------------------------

    public function testAVerificationLinkWorksOnce(): void
    {
        $this->register($this->invite(), 'ash@example.com', 'Ash');
        $token = $this->tokenFromEmail('/verify');
        $accounts = $this->accounts();

        self::assertSame(Accounts::LINK_READY, $accounts->verifyLink($token, $this->now));
        $player = $accounts->verify($token, $this->now);
        self::assertNotNull($player);
        self::assertTrue($player->emailVerified);

        self::assertNull($accounts->verify($token, $this->now), 'Used up.');
        self::assertSame(Accounts::LINK_CONFIRMED, $accounts->verifyLink($token, $this->now));
    }

    public function testAUsedLinkSaysConfirmedUntilItWouldHaveExpired(): void
    {
        $this->register($this->invite(), 'ash@example.com', 'Ash');
        $token = $this->tokenFromEmail('/verify');
        $accounts = $this->accounts();

        $this->advance(3600);
        self::assertNotNull($accounts->verify($token, $this->now));
        self::assertSame(0, $this->rows('verification_tokens'), 'A used link can never be used again.');
        self::assertSame(1, $this->rows('used_verification_tokens'));
        self::assertNull($this->db->fetchValue('SELECT id FROM used_verification_tokens WHERE token_hash = ?', [$token]), 'Stored hashed.');

        // The record keeps the link's own expiry: 24 hours after the email, not after the press.
        $this->advance(Rules::VERIFY_LIFETIME_SECONDS - 3600 - 1);
        self::assertSame(Accounts::LINK_CONFIRMED, $accounts->verifyLink($token, $this->now));
        self::assertNull($accounts->verify($token, $this->now), 'Pressing again confirms nothing.');

        $this->advance(1);
        self::assertSame(Accounts::LINK_EXPIRED, $accounts->verifyLink($token, $this->now));
    }

    public function testOldUsedLinksAreClearedWhenAnotherIsUsed(): void
    {
        $this->register($this->invite(), 'ash@example.com', 'Ash');
        self::assertNotNull($this->accounts()->verify($this->tokenFromEmail('/verify'), $this->now));

        $this->advance(Rules::VERIFY_LIFETIME_SECONDS);
        $this->register($this->invite(), 'bea@example.com', 'Bea');
        self::assertNotNull($this->accounts()->verify($this->tokenFromEmail('/verify'), $this->now));

        self::assertSame(1, $this->rows('used_verification_tokens'), "Ash's record had expired, so it went.");
    }

    public function testALinkThatNeverExistedOrWasReplacedSaysExpired(): void
    {
        $this->register($this->invite(), 'ash@example.com', 'Ash');
        $first = $this->tokenFromEmail('/verify');
        $accounts = $this->accounts();

        self::assertSame(Accounts::LINK_EXPIRED, $accounts->verifyLink(str_repeat('ab', 32), $this->now));
        self::assertSame(Accounts::LINK_EXPIRED, $accounts->verifyLink('not a token', $this->now));
        self::assertSame(Accounts::LINK_EXPIRED, $accounts->verifyLink('', $this->now));

        $this->advance(60);
        $accounts->resendVerification('ash@example.com', $this->now);
        self::assertSame(Accounts::LINK_EXPIRED, $accounts->verifyLink($first, $this->now), 'A replaced link was never used.');
    }

    public function testAVerificationLinkExpiresAfter24Hours(): void
    {
        $this->register($this->invite(), 'ash@example.com', 'Ash');
        $token = $this->tokenFromEmail('/verify');

        $this->advance(Rules::VERIFY_LIFETIME_SECONDS);

        self::assertSame(Accounts::LINK_EXPIRED, $this->accounts()->verifyLink($token, $this->now));
        self::assertNull($this->accounts()->verify($token, $this->now));
        self::assertFalse((bool) $this->players()->findByEmail('ash@example.com')?->emailVerified);
        self::assertSame(0, $this->rows('used_verification_tokens'), 'An expired link is not a used one.');
    }

    public function testVerificationTokensAreStoredHashed(): void
    {
        $this->register($this->invite(), 'ash@example.com', 'Ash');
        $token = $this->tokenFromEmail('/verify');

        self::assertNull($this->db->fetchValue('SELECT id FROM verification_tokens WHERE token_hash = ?', [$token]));
        self::assertNotNull($this->db->fetchValue('SELECT id FROM verification_tokens WHERE token_hash = ?', [hash('sha256', $token)]));
    }

    public function testResendingIsRateLimitedAndOnlyTheNewestLinkWorks(): void
    {
        $this->register($this->invite(), 'ash@example.com', 'Ash');
        $first = $this->tokenFromEmail('/verify');
        $accounts = $this->accounts();

        self::assertSame(Accounts::WAIT, $accounts->resendVerification('ash@example.com', $this->now), 'One a minute.');

        $this->advance(60);
        self::assertSame(Accounts::SENT, $accounts->resendVerification('ash@example.com', $this->now));
        $second = $this->tokenFromEmail('/verify');
        self::assertNotSame($first, $second);
        self::assertNull($accounts->verify($first, $this->now), 'The older link stopped working.');

        for ($i = 0; $i < 3; $i++) {
            $this->advance(60);
            self::assertSame(Accounts::SENT, $accounts->resendVerification('ash@example.com', $this->now));
        }
        $this->advance(60);
        self::assertSame(Accounts::WAIT, $accounts->resendVerification('ash@example.com', $this->now), 'Five a day.');
        self::assertCount(5, $this->sentEmails());
    }

    public function testResendingAnswersTheSameForAnAddressWithNoAccount(): void
    {
        $accounts = $this->accounts();

        self::assertSame(Accounts::SENT, $accounts->resendVerification('nobody@example.com', $this->now));
        self::assertSame(Accounts::WAIT, $accounts->resendVerification('nobody@example.com', $this->now));
        self::assertSame([], $this->sentEmails());
    }

    // Login --------------------------------------------------------------------------------

    public function testLogsInByEmailIgnoringCapitals(): void
    {
        $player = $this->makePlayer('ash@example.com');

        $result = $this->accounts()->attemptLogin('ASH@example.com', self::PASSWORD, self::IP, $this->now);

        self::assertSame(LoginResult::OK, $result->status);
        self::assertSame($player->id, $result->player?->id);
    }

    public function testAWrongPasswordAndAnUnknownEmailFailTheSameWay(): void
    {
        $this->makePlayer('ash@example.com');
        $accounts = $this->accounts();

        self::assertSame(LoginResult::FAILED, $accounts->attemptLogin('ash@example.com', 'wrong password here', self::IP, $this->now)->status);
        self::assertSame(LoginResult::FAILED, $accounts->attemptLogin('nobody@example.com', self::PASSWORD, self::IP, $this->now)->status);
    }

    public function testAnUnverifiedAccountCannotLogIn(): void
    {
        $this->makePlayer('ash@example.com', verified: false);

        self::assertSame(LoginResult::UNVERIFIED, $this->accounts()->attemptLogin('ash@example.com', self::PASSWORD, self::IP, $this->now)->status);
    }

    public function testFailuresBringGrowingDelaysButNeverALockout(): void
    {
        $this->makePlayer('ash@example.com');
        $accounts = $this->accounts();

        for ($i = 0; $i < Rules::LOGIN_PAIR_FREE_FAILURES; $i++) {
            self::assertSame(LoginResult::FAILED, $accounts->attemptLogin('ash@example.com', 'wrong password here', self::IP, $this->now)->status);
        }

        $wait = $accounts->attemptLogin('ash@example.com', self::PASSWORD, self::IP, $this->now);
        self::assertSame(LoginResult::WAIT, $wait->status, 'Even the right password waits.');
        self::assertSame(1, $wait->waitSeconds);

        $this->advance(1);
        self::assertSame(LoginResult::FAILED, $accounts->attemptLogin('ash@example.com', 'wrong password here', self::IP, $this->now)->status);
        self::assertSame(2, $accounts->attemptLogin('ash@example.com', self::PASSWORD, self::IP, $this->now)->waitSeconds);

        self::assertSame(
            LoginResult::OK,
            $accounts->attemptLogin('ash@example.com', self::PASSWORD, '198.51.100.1', $this->now)->status,
            'The real player on another network is never kept out.',
        );

        $this->advance(2);
        self::assertSame(LoginResult::OK, $accounts->attemptLogin('ash@example.com', self::PASSWORD, self::IP, $this->now)->status);
    }

    public function testOldHashesAreUpgradedAtLogin(): void
    {
        $player = $this->makePlayer('ash@example.com');
        $this->db->execute('UPDATE players SET password_hash = ? WHERE id = ?', [password_hash(self::PASSWORD, PASSWORD_BCRYPT), $player->id]);

        $this->accounts()->attemptLogin('ash@example.com', self::PASSWORD, self::IP, $this->now);

        self::assertStringStartsWith('$argon2id$', $this->players()->find($player->id)->passwordHash ?? '');
    }

    // Password reset -----------------------------------------------------------------------

    public function testAskingForAResetAnswersTheSameEitherWay(): void
    {
        $this->makePlayer('ash@example.com');
        $accounts = $this->accounts();

        self::assertTrue($accounts->requestReset('ash@example.com', self::IP, $this->now));
        self::assertTrue($accounts->requestReset('nobody@example.com', self::IP, $this->now));

        $emails = $this->sentEmails();
        self::assertCount(1, $emails);
        self::assertSame('Reset your Free Country password', $emails[0]['subject']);
    }

    public function testResetRequestsAreRateLimited(): void
    {
        $this->makePlayer('ash@example.com');
        $accounts = $this->accounts();

        for ($i = 0; $i < 5; $i++) {
            self::assertTrue($accounts->requestReset('ash@example.com', self::IP, $this->now));
        }
        self::assertCount(Rules::RESET_PER_EMAIL[0], $this->sentEmails(), 'Three emails an hour, quietly.');

        for ($i = 0; $i < 5; $i++) {
            $accounts->requestReset('other' . $i . '@example.com', self::IP, $this->now);
        }
        self::assertFalse($accounts->requestReset('ash@example.com', self::IP, $this->now), 'Ten requests an hour from one network.');
    }

    public function testAResetLinkWorksOnceAndEndsEveryLogin(): void
    {
        $player = $this->makePlayer('ash@example.com');
        $remember = new RememberTokens($this->db);
        $remember->issue($player->id, $this->now);
        $remember->issue($player->id, $this->now);
        $accounts = $this->accounts();
        $accounts->requestReset('ash@example.com', self::IP, $this->now);
        $token = $this->tokenFromEmail('/reset');

        self::assertSame($player->id, $accounts->resetPlayer($token, $this->now)?->id);
        $changed = $accounts->completeReset($token, PasswordPolicy::hash('a brand new passphrase'), $this->now);

        self::assertNotNull($changed);
        self::assertTrue(password_verify('a brand new passphrase', $changed->passwordHash));
        self::assertSame($player->sessionEpoch + 1, $changed->sessionEpoch, 'Every session ends.');
        self::assertSame(0, $this->rows('remember_tokens'), 'Every remember-me token ends.');
        self::assertNull($accounts->completeReset($token, PasswordPolicy::hash('another one entirely'), $this->now), 'Used up.');

        $emails = $this->sentEmails();
        self::assertSame('Your Free Country password was changed', $emails[count($emails) - 1]['subject']);
    }

    public function testAResetLinkExpiresAfterOneHour(): void
    {
        $this->makePlayer('ash@example.com');
        $accounts = $this->accounts();
        $accounts->requestReset('ash@example.com', self::IP, $this->now);
        $token = $this->tokenFromEmail('/reset');

        $this->advance(Rules::RESET_LIFETIME_SECONDS);

        self::assertNull($accounts->resetPlayer($token, $this->now));
        self::assertNull($accounts->completeReset($token, PasswordPolicy::hash('a brand new passphrase'), $this->now));
    }

    public function testAResetAlsoConfirmsTheEmail(): void
    {
        $this->makePlayer('ash@example.com', verified: false);
        $accounts = $this->accounts();
        $accounts->requestReset('ash@example.com', self::IP, $this->now);

        $changed = $accounts->completeReset($this->tokenFromEmail('/reset'), PasswordPolicy::hash('a brand new passphrase'), $this->now);

        self::assertTrue((bool) $changed?->emailVerified);
    }

    private function register(string $code, string $email, string $name): string
    {
        $id = $this->db->fetchValue('SELECT id FROM invite_codes WHERE code_hash = ?', [InviteCodes::hash($code)]);
        self::assertIsInt($id);

        return $this->accounts()->register($id, $email, PasswordPolicy::hash(self::PASSWORD), $name, 4, 2001, Background::Nurse, $this->now);
    }
}
