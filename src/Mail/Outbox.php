<?php

declare(strict_types=1);

namespace FreeCountry\Mail;

use FreeCountry\Support\Logger;

/**
 * Emails waiting to go out once the page has been sent.
 *
 * Sending takes a second or so. If it happened during the request, a page that sends an email
 * (the account exists) would load slower than one that doesn't (it doesn't), and the timing
 * would tell an attacker which emails have accounts. So the front controller sends the page
 * first, closes the connection, and only then empties the outbox.
 *
 * A failed send is logged and never shown to the player, who can always ask for another email.
 */
final class Outbox
{
    /** @var list<Email> */
    private array $queue = [];

    public function __construct(
        private readonly Mailer $mailer,
        private readonly Logger $logger,
    ) {
    }

    public function add(Email $email): void
    {
        $this->queue[] = $email;
    }

    /**
     * @return list<Email>
     */
    public function pending(): array
    {
        return $this->queue;
    }

    /**
     * Send everything waiting. Returns how many went out.
     */
    public function flush(): int
    {
        $sent = 0;
        $queue = $this->queue;
        $this->queue = [];

        foreach ($queue as $email) {
            try {
                $this->mailer->send($email);
                $sent++;
            } catch (MailException $exception) {
                $this->logger->error('An email could not be sent.', [
                    'subject' => $email->subject,
                    'reason' => $exception->getMessage(),
                ]);
            }
        }

        return $sent;
    }
}
