<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Http\Cookie;
use FreeCountry\Http\Request;
use FreeCountry\Security\Csrf;
use FreeCountry\Security\SessionStore;
use FreeCountry\Support\Logger;

/**
 * Who is logged in, on this request.
 *
 * A login lives in the PHP session. The session remembers the player and the player's session
 * epoch at login. Changing or resetting the password, or a stolen remember-me token, raises the
 * epoch in the database, which ends every session everywhere at its next request.
 *
 * With "keep me logged in", the device also gets a remember-me cookie (see RememberTokens).
 * When the session is gone, the cookie logs the player back in. While a visit goes on, the
 * token is replaced at most once an hour, so the 30 days always count from the latest visit.
 *
 * Cookies to set or clear collect here; the App adds them to whatever response goes out.
 */
final class Auth
{
    public const REMEMBER_COOKIE = 'fc_remember';

    private const PLAYER = 'auth_player';
    private const EPOCH = 'auth_epoch';
    private const RENEWED = 'auth_remember_renewed';

    /** @var array<string, Cookie> */
    private array $cookies = [];

    private bool $resolved = false;

    private ?Player $player = null;

    public function __construct(
        private readonly SessionStore $session,
        private readonly Csrf $csrf,
        private readonly Players $players,
        private readonly RememberTokens $remember,
        private readonly Logger $logger,
        private readonly bool $secureCookies,
    ) {
    }

    /**
     * The logged-in player, or null. Works it out once per request.
     */
    public function player(Request $request, \DateTimeInterface $now): ?Player
    {
        if (!$this->resolved) {
            $this->resolved = true;
            $this->player = $this->fromSession() ?? $this->fromRememberCookie($request, $now);
            if ($this->player !== null) {
                $this->renewRememberCookie($request, $now);
            }
        }

        return $this->player;
    }

    /**
     * The player player() already found logged in this request, or null. It never looks for one
     * itself, so a page that didn't ask has none.
     */
    public function known(): ?Player
    {
        return $this->resolved ? $this->player : null;
    }

    /**
     * Log a player in on this device. The password was checked already.
     */
    public function login(Player $player, bool $remember, Request $request, \DateTimeInterface $now): void
    {
        $this->startSession($player, $now);

        $old = $this->rememberValue($request);
        if ($old !== null) {
            $this->remember->revoke($old, $player->id);
        }

        if ($remember) {
            $this->setRememberCookie($this->remember->issue($player->id, $now));
        } elseif ($old !== null) {
            $this->clearRememberCookie();
        }

        $this->players->recordLogin($player->id, $request->ip, $now);
    }

    /**
     * Log out this device: its session and its remember-me token. Other devices stay logged in.
     */
    public function logout(Request $request): void
    {
        $playerId = $this->sessionPlayerId();
        $value = $this->rememberValue($request);
        if ($playerId !== null && $value !== null) {
            $this->remember->revoke($value, $playerId);
        }
        if ($value !== null) {
            $this->clearRememberCookie();
        }

        $this->endSession();
    }

    /**
     * End every session and every remember-me token the player has, on every device, this one
     * included. Used when the password changes and when a stolen token turns up.
     */
    public function endEverywhere(int $playerId, Request $request): void
    {
        $this->remember->revokeAll($playerId);
        $this->players->endSessions($playerId);

        if ($this->rememberValue($request) !== null) {
            $this->clearRememberCookie();
        }
        if ($this->sessionPlayerId() === $playerId) {
            $this->endSession();
        }
    }

    /**
     * Cookies this request sets or clears.
     *
     * @return list<Cookie>
     */
    public function cookies(): array
    {
        return array_values($this->cookies);
    }

    private function fromSession(): ?Player
    {
        $playerId = $this->sessionPlayerId();
        if ($playerId === null) {
            return null;
        }

        $player = $this->players->find($playerId);
        $epoch = $this->session->get(self::EPOCH);
        if ($player === null || !$player->emailVerified || $epoch !== $player->sessionEpoch) {
            // The password changed, a stolen token turned up, or the account is gone.
            $this->endSession();

            return null;
        }

        return $player;
    }

    private function fromRememberCookie(Request $request, \DateTimeInterface $now): ?Player
    {
        $value = $this->rememberValue($request);
        if ($value === null) {
            return null;
        }

        $result = $this->remember->use($value, $now);

        if ($result->status === RememberResult::STOLEN) {
            // An old token came back: someone copied the cookie. End everything for this player.
            $this->logger->warning('A replaced remember-me token was used again. Logged the player out everywhere.', [
                'player' => $result->playerId,
            ]);
            if ($result->playerId !== null) {
                $this->players->endSessions($result->playerId);
            }
            $this->clearRememberCookie();

            return null;
        }

        if ($result->playerId === null || $result->status === RememberResult::INVALID) {
            $this->clearRememberCookie();

            return null;
        }

        $player = $this->players->find($result->playerId);
        if ($player === null || !$player->emailVerified) {
            $this->clearRememberCookie();

            return null;
        }

        if ($result->status === RememberResult::VALID && $result->newValue !== null) {
            $this->setRememberCookie($result->newValue);
        }
        // On GRACE another request replaced the token a moment ago and set the new cookie.

        $this->startSession($player, $now);

        return $player;
    }

    /**
     * Replace the remember-me token once an hour while the player keeps playing.
     */
    private function renewRememberCookie(Request $request, \DateTimeInterface $now): void
    {
        $value = $this->rememberValue($request);
        $player = $this->player;
        if ($value === null || $player === null || isset($this->cookies[$this->rememberCookieName()])) {
            return;
        }

        $renewed = $this->session->get(self::RENEWED);
        if (is_int($renewed) && $now->getTimestamp() - $renewed < Rules::REMEMBER_RENEW_SECONDS) {
            return;
        }

        $result = $this->remember->use($value, $now);
        $this->session->set(self::RENEWED, $now->getTimestamp());

        if ($result->status === RememberResult::VALID && $result->playerId === $player->id && $result->newValue !== null) {
            $this->setRememberCookie($result->newValue);

            return;
        }

        if ($result->status === RememberResult::STOLEN && $result->playerId !== null) {
            $this->logger->warning('A replaced remember-me token was used again. Logged the player out everywhere.', [
                'player' => $result->playerId,
            ]);
            $this->players->endSessions($result->playerId);
            $this->clearRememberCookie();
            if ($result->playerId === $player->id) {
                $this->endSession();
                $this->player = null;
            }

            return;
        }

        if ($result->status === RememberResult::INVALID) {
            $this->clearRememberCookie();
        }
    }

    private function startSession(Player $player, \DateTimeInterface $now): void
    {
        // A new session ID at every login, so an ID planted before login is worthless after it.
        $this->session->clear();
        $this->session->regenerate();
        $this->csrf->rotate();
        $this->session->set(self::PLAYER, $player->id);
        $this->session->set(self::EPOCH, $player->sessionEpoch);
        $this->session->set(self::RENEWED, $now->getTimestamp());
        $this->player = $player;
        $this->resolved = true;
    }

    private function endSession(): void
    {
        $this->session->clear();
        $this->session->regenerate();
        $this->csrf->rotate();
        $this->player = null;
        $this->resolved = true;
    }

    private function sessionPlayerId(): ?int
    {
        $playerId = $this->session->get(self::PLAYER);

        return is_int($playerId) ? $playerId : null;
    }

    private function rememberCookieName(): string
    {
        return Cookie::nameFor(self::REMEMBER_COOKIE, $this->secureCookies);
    }

    private function rememberValue(Request $request): ?string
    {
        $value = $request->cookie($this->rememberCookieName());

        return $value === null || $value === '' ? null : $value;
    }

    private function setRememberCookie(string $value): void
    {
        $cookie = Cookie::set(self::REMEMBER_COOKIE, $value, Rules::REMEMBER_LIFETIME_SECONDS, $this->secureCookies);
        $this->cookies[$cookie->name] = $cookie;
    }

    private function clearRememberCookie(): void
    {
        $cookie = Cookie::clear(self::REMEMBER_COOKIE, $this->secureCookies);
        $this->cookies[$cookie->name] = $cookie;
    }
}
