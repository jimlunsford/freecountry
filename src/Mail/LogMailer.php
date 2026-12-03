<?php

declare(strict_types=1);

namespace FreeCountry\Mail;

use FreeCountry\Support\Logger;

/**
 * Writes each email to the log instead of sending it. For tests and local runs
 * (mail.transport "log"). Production refuses this setting.
 */
final class LogMailer implements Mailer
{
    public const MESSAGE = 'Email written to the log, not sent.';

    public function __construct(private readonly Logger $logger)
    {
    }

    public function send(Email $email): void
    {
        $this->logger->info(self::MESSAGE, [
            'to' => $email->to,
            'subject' => $email->subject,
            'text' => $email->text,
        ]);
    }
}
