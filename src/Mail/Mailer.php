<?php

declare(strict_types=1);

namespace FreeCountry\Mail;

interface Mailer
{
    /**
     * @throws MailException When the email could not be handed over.
     */
    public function send(Email $email): void;
}
