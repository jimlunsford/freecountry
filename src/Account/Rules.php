<?php

declare(strict_types=1);

namespace FreeCountry\Account;

/**
 * Every account and security number in one place: lengths, ages, link lifetimes and limits.
 *
 * These are rules, not game numbers, so they live here and not in config/balance.php.
 * Change one here and the code, the forms and the tests follow.
 */
final class Rules
{
    // Passwords ------------------------------------------------------------------------------

    /** Shortest password, counted in characters. Any characters count, spaces too. */
    public const PASSWORD_MIN = 12;

    /** Longest password. A long passphrase is welcome; this only bounds the work of hashing. */
    public const PASSWORD_MAX = 256;

    /**
     * Argon2id settings: OWASP's lighter recommended set (19 MiB, 2 passes, 1 thread).
     * Strong, and light enough that a burst of logins can't crowd out the server's other sites.
     */
    public const HASH_OPTIONS = ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1];

    // Player names ---------------------------------------------------------------------------

    public const NAME_MIN = 3;

    public const NAME_MAX = 20;

    // Age ------------------------------------------------------------------------------------

    /** Players must be at least this old. */
    public const MIN_AGE = 13;

    /** The oldest birth year the form offers, counted back from this year. */
    public const OLDEST_AGE = 110;

    /** How long a browser that gave an age under 13 stays turned away from sign-up. */
    public const UNDER_AGE_BLOCK_SECONDS = 30 * 86400;

    // Links and codes ------------------------------------------------------------------------

    /** Invite codes expire this long after they are made. */
    public const INVITE_LIFETIME_SECONDS = 30 * 86400;

    /** Email verification links. */
    public const VERIFY_LIFETIME_SECONDS = 24 * 3600;

    /** Password reset links. */
    public const RESET_LIFETIME_SECONDS = 3600;

    // Staying logged in ----------------------------------------------------------------------

    /** A device stays logged in this long after its last visit. */
    public const REMEMBER_LIFETIME_SECONDS = 30 * 86400;

    /**
     * The remember-me token is replaced at most this often while a visit goes on, so its
     * 30 days always count from the latest visit without a database write on every page.
     */
    public const REMEMBER_RENEW_SECONDS = 3600;

    /**
     * A token that was just replaced still works for this long, without being replaced again.
     * Two pages opened at once both carry the old token; the second must not look like theft.
     */
    public const REMEMBER_GRACE_SECONDS = 60;

    // Login throttle (the Bonumark Stream pattern, see LoginThrottle) ------------------------

    /** Failures older than this are forgotten. */
    public const LOGIN_WINDOW_SECONDS = 3600;

    /** Failures allowed for one account from one network before delays start. */
    public const LOGIN_PAIR_FREE_FAILURES = 5;

    /** Failures allowed from one network, across all accounts, before delays start. */
    public const LOGIN_NETWORK_FREE_FAILURES = 20;

    /** The first delay. Each further failure doubles it. */
    public const LOGIN_BASE_DELAY_SECONDS = 1;

    /** The longest delay. There is never a hard lockout. */
    public const LOGIN_MAX_DELAY_SECONDS = 900;

    // Rate limits: [most events, per this many seconds] ---------------------------------------

    /** Verification emails for one account: one a minute, five a day. */
    public const RESEND_PER_MINUTE = [1, 60];

    public const RESEND_PER_DAY = [5, 86400];

    /** Password reset emails for one address: three an hour. */
    public const RESET_PER_EMAIL = [3, 3600];

    /** Password reset requests from one network: ten an hour. */
    public const RESET_PER_NETWORK = [10, 3600];

    /** "You already have an account" notes to one address: three a day. */
    public const ACCOUNT_NOTE_PER_EMAIL = [3, 86400];

    /** Wrong invite codes from one network: ten an hour. */
    public const INVITE_FAILURES_PER_NETWORK = [10, 3600];

    /** Rate limit records older than this are deleted. Longer than every window above. */
    public const RATE_LIMIT_KEEP_SECONDS = 2 * 86400;
}
