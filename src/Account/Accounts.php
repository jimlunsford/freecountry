<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Database\Database;
use FreeCountry\Mail\AccountEmails;
use FreeCountry\Mail\Outbox;
use FreeCountry\Support\Network;

/**
 * The account flows: making an account, confirming the email, logging in and resetting the
 * password.
 *
 * Nothing here says whether an email address has an account. Sign-up, resending the
 * confirmation and asking for a reset give the same answer either way, and emails go out after
 * the page is sent (see Outbox), so not even the timing differs.
 */
final class Accounts
{
    public const REGISTERED = 'registered';
    public const EMAIL_TAKEN = 'email_taken';
    public const NAME_TAKEN = 'name_taken';
    public const INVITE_GONE = 'invite_gone';

    public const SENT = 'sent';
    public const WAIT = 'wait';

    /** A confirmation link that still works. */
    public const LINK_READY = 'ready';

    /** A confirmation link that was used, for an email that is confirmed. */
    public const LINK_CONFIRMED = 'confirmed';

    /** A confirmation link that expired, was replaced by a newer one or never existed. */
    public const LINK_EXPIRED = 'expired';

    /**
     * A real Argon2id hash of a throwaway password. A login for an unknown email checks against
     * it, so it takes as long as one for a real account.
     */
    private const DUMMY_HASH = '$argon2id$v=19$m=19456,t=2,p=1$dHVUZUt0OUVIMDgzR2pXLw$BWEX5gfHmH1FcZM71o3N76rQsgdLKsyOKGjn/AglwJQ';

    private const SCOPE_VERIFY = 'verify-email';
    private const SCOPE_EXISTS = 'account-exists-email';
    private const SCOPE_RESET_EMAIL = 'reset-email';
    private const SCOPE_RESET_NETWORK = 'reset-network';
    private const SCOPE_INVITE_NETWORK = 'invite-failure-network';

    /**
     * The rate-limit scopes counted against an email address. Deleting a player clears these.
     * A new scope keyed by email goes in this list too.
     */
    public const EMAIL_LIMIT_SCOPES = [self::SCOPE_VERIFY, self::SCOPE_EXISTS, self::SCOPE_RESET_EMAIL];

    public function __construct(
        private readonly Database $db,
        private readonly Players $players,
        private readonly InviteCodes $invites,
        private readonly EmailTokens $verifyTokens,
        private readonly EmailTokens $resetTokens,
        private readonly RememberTokens $remember,
        private readonly LoginThrottle $throttle,
        private readonly RateLimiter $limits,
        private readonly Outbox $outbox,
        private readonly AccountEmails $emails,
    ) {
    }

    // Sign-up -------------------------------------------------------------------------------

    /**
     * Check an invite code typed at the first step. Wrong codes count against the network,
     * so nobody can guess codes quickly.
     *
     * @return array{id: int|null, problem: string|null}
     */
    public function checkInvite(string $code, string $ip, \DateTimeInterface $now): array
    {
        $network = Network::key($ip);
        if ($this->limits->reached(self::SCOPE_INVITE_NETWORK, $network, Rules::INVITE_FAILURES_PER_NETWORK, $now)) {
            return ['id' => null, 'problem' => 'Too many wrong codes from your network. Try again in an hour.'];
        }

        $result = $this->invites->check($code, $now);
        if ($result['id'] === null && InviteCodes::normalize($code) !== '') {
            $this->limits->hit(self::SCOPE_INVITE_NETWORK, $network, $now);
        }

        return $result;
    }

    /**
     * The last step of sign-up: make the account and spend the invite code, together or not at all.
     *
     * If the email already has an account, nothing is made and the invite isn't spent. The owner
     * gets a note instead, and the player sees the same "check your email" page as everyone else.
     */
    public function register(
        int $inviteId,
        string $email,
        string $passwordHash,
        string $name,
        int $birthMonth,
        int $birthYear,
        Background $background,
        \DateTimeInterface $now,
    ): string {
        if ($this->players->emailTaken($email)) {
            $this->noteAccountExists($email, $now);

            return self::EMAIL_TAKEN;
        }

        if ($this->players->nameTaken($name)) {
            return self::NAME_TAKEN;
        }

        try {
            $playerId = $this->db->transaction(function () use ($inviteId, $email, $passwordHash, $name, $birthMonth, $birthYear, $background, $now): int {
                $playerId = $this->players->create($email, $passwordHash, $name, $birthMonth, $birthYear, $background, $now);
                if (!$this->invites->spend($inviteId, $playerId, $now)) {
                    throw new InviteGone();
                }

                return $playerId;
            });
        } catch (InviteGone) {
            return self::INVITE_GONE;
        } catch (\PDOException $exception) {
            // Another sign-up took the email or the name a moment ago.
            if ($exception->getCode() !== '23000') {
                throw $exception;
            }
            if ($this->players->emailTaken($email)) {
                $this->noteAccountExists($email, $now);

                return self::EMAIL_TAKEN;
            }
            if ($this->players->nameTaken($name)) {
                return self::NAME_TAKEN;
            }

            throw $exception;
        }

        $player = $this->players->find($playerId);
        if ($player === null) {
            throw new \RuntimeException('The new account could not be read back.');
        }

        $this->limits->hit(self::SCOPE_VERIFY, EmailAddress::key($email), $now);
        $this->sendVerification($player, $now);

        return self::REGISTERED;
    }

    // Email confirmation ---------------------------------------------------------------------

    /**
     * Send another confirmation link. Answers the same whether or not the address has an
     * unconfirmed account: SENT, or WAIT when this address asked too recently or too often.
     */
    public function resendVerification(string $email, \DateTimeInterface $now): string
    {
        $key = EmailAddress::key($email);
        if (
            $this->limits->reached(self::SCOPE_VERIFY, $key, Rules::RESEND_PER_MINUTE, $now)
            || $this->limits->reached(self::SCOPE_VERIFY, $key, Rules::RESEND_PER_DAY, $now)
        ) {
            return self::WAIT;
        }

        $this->limits->hit(self::SCOPE_VERIFY, $key, $now);

        $player = $this->players->findByEmail($email);
        if ($player !== null && !$player->emailVerified) {
            $this->sendVerification($player, $now);
        }

        return self::SENT;
    }

    /**
     * What a confirmation link would do now: LINK_READY if it still works, LINK_CONFIRMED if it
     * was already used and its email is confirmed, LINK_EXPIRED otherwise. Uses nothing up,
     * confirms nothing and logs nobody in.
     *
     * @return self::LINK_*
     */
    public function verifyLink(string $token, \DateTimeInterface $now): string
    {
        if ($this->verifyTokens->peek($token, $now) !== null) {
            return self::LINK_READY;
        }

        $playerId = $this->verifyTokens->usedBy($token, $now);
        $player = $playerId === null ? null : $this->players->find($playerId);

        return $player !== null && $player->emailVerified ? self::LINK_CONFIRMED : self::LINK_EXPIRED;
    }

    /**
     * Use a confirmation link. Returns the player, or null if the link expired, was used or is wrong.
     */
    public function verify(string $token, \DateTimeInterface $now): ?Player
    {
        $playerId = $this->verifyTokens->consume($token, $now);
        if ($playerId === null) {
            return null;
        }

        $this->players->markVerified($playerId, $now);
        $this->verifyTokens->revokeAll($playerId);

        return $this->players->find($playerId);
    }

    // Login --------------------------------------------------------------------------------

    public function attemptLogin(string $email, string $password, string $ip, \DateTimeInterface $now): LoginResult
    {
        $wait = $this->throttle->waitSeconds($email, $ip, $now);
        if ($wait > 0) {
            return LoginResult::wait($wait);
        }

        $player = EmailAddress::problem($email) === null ? $this->players->findByEmail($email) : null;

        // Unknown emails are checked against a dummy hash, so they take just as long.
        $matches = password_verify($password, $player->passwordHash ?? self::DUMMY_HASH) && $player !== null;
        $this->throttle->record($email, $ip, $matches, $now);

        if (!$matches) {
            return LoginResult::failed();
        }

        if (PasswordPolicy::needsRehash($player->passwordHash)) {
            $this->players->rehash($player->id, PasswordPolicy::hash($password));
        }

        return $player->emailVerified ? LoginResult::ok($player) : LoginResult::unverified($player);
    }

    // Password reset -----------------------------------------------------------------------

    /**
     * Ask for a reset link. Returns false only when this network asked too often. Otherwise the
     * answer is the same whether or not the address has an account.
     */
    public function requestReset(string $email, string $ip, \DateTimeInterface $now): bool
    {
        $network = Network::key($ip);
        if ($this->limits->reached(self::SCOPE_RESET_NETWORK, $network, Rules::RESET_PER_NETWORK, $now)) {
            return false;
        }
        $this->limits->hit(self::SCOPE_RESET_NETWORK, $network, $now);

        $key = EmailAddress::key($email);
        if ($this->limits->reached(self::SCOPE_RESET_EMAIL, $key, Rules::RESET_PER_EMAIL, $now)) {
            // Quietly send nothing more. The page reads the same.
            return true;
        }
        $this->limits->hit(self::SCOPE_RESET_EMAIL, $key, $now);

        $player = $this->players->findByEmail($email);
        if ($player !== null) {
            $token = $this->resetTokens->issue($player->id, $now);
            $this->outbox->add($this->emails->reset($player->email, $player->name, $token));
        }

        return true;
    }

    /**
     * The player a reset link belongs to, if it still works. Does not use it up.
     */
    public function resetPlayer(string $token, \DateTimeInterface $now): ?Player
    {
        $playerId = $this->resetTokens->peek($token, $now);

        return $playerId === null ? null : $this->players->find($playerId);
    }

    /**
     * Use a reset link to set a new password (already checked and hashed). Ends every session
     * and every remember-me token, confirms the email (the link proved it) and sends a
     * "password changed" email. Returns null if the link expired or was used.
     */
    public function completeReset(string $token, string $passwordHash, \DateTimeInterface $now): ?Player
    {
        $playerId = $this->resetTokens->consume($token, $now);
        if ($playerId === null) {
            return null;
        }

        $this->changePassword($playerId, $passwordHash, $now);
        $this->players->markVerified($playerId, $now);
        $this->resetTokens->revokeAll($playerId);

        return $this->players->find($playerId);
    }

    /**
     * Set a new password hash. Every session and every remember-me token ends, on every device,
     * and the player gets a "password changed" email.
     */
    public function changePassword(int $playerId, string $passwordHash, \DateTimeInterface $now): void
    {
        $this->players->setPasswordHash($playerId, $passwordHash, $now);
        $this->remember->revokeAll($playerId);

        $player = $this->players->find($playerId);
        if ($player !== null) {
            $this->outbox->add($this->emails->passwordChanged($player->email, $player->name));
        }
    }

    // Helpers ------------------------------------------------------------------------------

    private function sendVerification(Player $player, \DateTimeInterface $now): void
    {
        $token = $this->verifyTokens->issue($player->id, $now);
        $this->outbox->add($this->emails->verify($player->email, $player->name, $token));
    }

    /**
     * Tell an account's owner someone tried to sign up with their email. A few a day at most,
     * so sign-up can't be used to flood an inbox.
     */
    private function noteAccountExists(string $email, \DateTimeInterface $now): void
    {
        $key = EmailAddress::key($email);
        if ($this->limits->reached(self::SCOPE_EXISTS, $key, Rules::ACCOUNT_NOTE_PER_EMAIL, $now)) {
            return;
        }
        $this->limits->hit(self::SCOPE_EXISTS, $key, $now);

        $player = $this->players->findByEmail($email);
        if ($player !== null) {
            $this->outbox->add($this->emails->accountExists($player->email));
        }
    }
}
