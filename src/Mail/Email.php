<?php

declare(strict_types=1);

namespace FreeCountry\Mail;

/**
 * One email to one person: plain text, plus a simple HTML version in the game's look.
 */
final class Email
{
    /** Every game email comes from here. */
    public const FROM_ADDRESS = 'noreply@freecountrygame.com';

    public const FROM_NAME = 'Free Country';

    /** Replies go to a person. */
    public const REPLY_TO = 'support@freecountrygame.com';

    public function __construct(
        public readonly string $to,
        public readonly string $subject,
        public readonly string $text,
        public readonly string $html,
    ) {
    }
}
