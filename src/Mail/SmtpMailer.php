<?php

declare(strict_types=1);

namespace FreeCountry\Mail;

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Sends email through an SMTP relay (Brevo's) with PHPMailer.
 *
 * Port 465 is TLS from the first byte. Any other port must offer STARTTLS, or nothing is sent,
 * so the login never crosses the network in the clear. Certificates are always checked.
 * The emails carry no tracking pixel and no X-Mailer header.
 */
final class SmtpMailer implements Mailer
{
    private const TIMEOUT_SECONDS = 15;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $user,
        #[\SensitiveParameter]
        private readonly string $password,
        private readonly string $hostname,
    ) {
    }

    public function send(Email $email): void
    {
        try {
            $this->message($email)->send();
        } catch (PHPMailerException $exception) {
            throw new MailException('The SMTP relay did not take the email: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * The email, ready to send, with every setting in place. Tests build the message from it
     * without sending.
     *
     * @throws PHPMailerException
     */
    public function message(Email $email): PHPMailer
    {
        $mail = new PHPMailer(true);

        $mail->isSMTP();
        $mail->Host = $this->host;
        $mail->Port = $this->port;
        $mail->SMTPSecure = $this->port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        // Never fall back to a plain connection.
        $mail->SMTPAutoTLS = true;
        $mail->SMTPAuth = true;
        $mail->Username = $this->user;
        $mail->Password = $this->password;
        $mail->Timeout = self::TIMEOUT_SECONDS;
        // The site's own name in the greeting and the Message-ID, never the server's.
        $mail->Hostname = $this->hostname;
        $mail->Helo = $this->hostname;
        // A single space leaves the X-Mailer header out.
        $mail->XMailer = ' ';
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Encoding = PHPMailer::ENCODING_QUOTED_PRINTABLE;

        $mail->setFrom(Email::FROM_ADDRESS, Email::FROM_NAME, false);
        $mail->addReplyTo(Email::REPLY_TO, Email::FROM_NAME);
        $mail->addAddress($email->to);
        $mail->Subject = $email->subject;
        $mail->isHTML(true);
        $mail->Body = $email->html;
        $mail->AltBody = $email->text;

        return $mail;
    }

    /**
     * Keep the SMTP key out of var_dump() and debug output.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['host' => $this->host, 'port' => $this->port, 'user' => $this->user, 'password' => '(hidden)'];
    }
}
