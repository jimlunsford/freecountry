<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Mail;

use FreeCountry\Clock\GameClock;
use FreeCountry\Design\Palette;
use FreeCountry\Mail\AccountEmails;
use FreeCountry\Mail\Email;
use FreeCountry\Mail\LogMailer;
use FreeCountry\Mail\MailException;
use FreeCountry\Mail\Mailer;
use FreeCountry\Mail\Outbox;
use FreeCountry\Mail\SmtpMailer;
use FreeCountry\Security\Csrf;
use FreeCountry\Support\Logger;
use FreeCountry\Tests\Support\ArraySessionStore;
use FreeCountry\Tests\Support\TempDirectory;
use FreeCountry\View\Art;
use FreeCountry\View\Assets;
use FreeCountry\View\View;
use PHPUnit\Framework\TestCase;

final class MailTest extends TestCase
{
    use TempDirectory;

    private const ROOT = __DIR__ . '/../../..';

    public function testEveryEmailIsFromTheGameWithRepliesToSupport(): void
    {
        $mail = $this->smtp(465)->message($this->emails()->verify('player@example.com', 'Ash', str_repeat('a', 64)));
        $mail->preSend();
        $message = $mail->getSentMIMEMessage();

        self::assertStringContainsString('From: Free Country <noreply@freecountrygame.com>', $message);
        self::assertStringContainsString('Reply-To: Free Country <support@freecountrygame.com>', $message);
        self::assertStringContainsString('To: player@example.com', $message);
        self::assertStringContainsString('Subject: Confirm your email for Free Country', $message);
        self::assertStringContainsString('multipart/alternative', $message, 'Plain text and HTML.');
        self::assertStringContainsString('Content-Type: text/plain', $message);
        self::assertStringContainsString('Content-Type: text/html', $message);
        self::assertStringNotContainsString('X-Mailer', $message);
        self::assertStringContainsString('@dev.freecountrygame.com>', $message, 'The Message-ID names the site, not the server.');
    }

    public function testThePortDecidesTheKindOfTls(): void
    {
        self::assertSame('ssl', $this->smtp(465)->message($this->sample())->SMTPSecure, '465 is TLS from the first byte.');
        self::assertSame('tls', $this->smtp(587)->message($this->sample())->SMTPSecure, 'Any other port must use STARTTLS.');
        self::assertTrue($this->smtp(587)->message($this->sample())->SMTPAuth);
    }

    public function testTheSmtpKeyStaysOutOfDebugOutput(): void
    {
        ob_start();
        var_dump($this->smtp(465));
        $dump = (string) ob_get_clean();

        self::assertStringNotContainsString('relay-key-secret', $dump);
    }

    public function testAccountEmailsCarryTheirLinkAndNoTracking(): void
    {
        $token = str_repeat('b', 64);
        $emails = [
            $this->emails()->verify('p@example.com', 'Ash', $token),
            $this->emails()->reset('p@example.com', 'Ash', $token),
            $this->emails()->accountExists('p@example.com'),
            $this->emails()->passwordChanged('p@example.com', 'Ash'),
        ];

        self::assertStringContainsString('https://dev.freecountrygame.com/verify?token=' . $token, $emails[0]->text);
        self::assertStringContainsString('24 hours', $emails[0]->text);
        self::assertStringContainsString('https://dev.freecountrygame.com/reset?token=' . $token, $emails[1]->text);
        self::assertStringContainsString('one hour', $emails[1]->text);
        self::assertStringContainsString('https://dev.freecountrygame.com/forgot', $emails[2]->text);
        self::assertStringContainsString('Every device was logged out', $emails[3]->text);

        foreach ($emails as $email) {
            self::assertStringContainsString('support@freecountrygame.com', $email->text);
            self::assertStringNotContainsString('<img', $email->html, 'No tracking pixel, no remote images.');
            self::assertDoesNotMatchRegularExpression('#(?:src|href)="http://#', $email->html);
            self::assertStringContainsString('#0e110c', $email->html, 'The game look, from the color tokens.');
        }
    }

    public function testNamesInEmailsAreEscapedInTheHtml(): void
    {
        $email = $this->emails()->verify('p@example.com', '<b>Ash</b>', str_repeat('c', 64));

        self::assertStringNotContainsString('<b>Ash</b>', $email->html);
        self::assertStringContainsString('&lt;b&gt;Ash&lt;/b&gt;', $email->html);
    }

    public function testTheLogMailerWritesEmailsToTheLogInsteadOfSending(): void
    {
        $logger = new Logger($this->makeTempDirectory() . '/mail.log');
        (new LogMailer($logger))->send($this->sample());

        $log = (string) file_get_contents($logger->path());
        self::assertStringContainsString(LogMailer::MESSAGE, $log);
        self::assertStringContainsString('"to":"player@example.com"', $log);
        self::assertStringContainsString('Hello there', $log);
    }

    public function testTheOutboxSendsLaterAndLogsFailuresWithoutTheAddress(): void
    {
        $logger = new Logger($this->makeTempDirectory() . '/mail.log');
        $failing = new class implements Mailer {
            public int $tries = 0;

            public function send(Email $email): void
            {
                $this->tries++;
                throw new MailException('Relay said no.');
            }
        };
        $outbox = new Outbox($failing, $logger);

        $outbox->add($this->sample());
        self::assertSame(0, $failing->tries, 'Nothing goes out until the page is sent.');
        self::assertCount(1, $outbox->pending());

        self::assertSame(0, $outbox->flush());
        self::assertSame(1, $failing->tries);
        self::assertSame([], $outbox->pending());

        $log = (string) file_get_contents($logger->path());
        self::assertStringContainsString('An email could not be sent.', $log);
        self::assertStringContainsString('Relay said no.', $log);
        self::assertStringNotContainsString('player@example.com', $log);
    }

    private function sample(): Email
    {
        return new Email('player@example.com', 'Hello', 'Hello there', '<p>Hello there</p>');
    }

    private function smtp(int $port): SmtpMailer
    {
        return new SmtpMailer('smtp-relay.example.com', $port, 'relay-user', 'relay-key-secret', 'dev.freecountrygame.com');
    }

    private function emails(): AccountEmails
    {
        $root = (string) realpath(self::ROOT);
        $assets = new Assets($root . '/public');
        $view = new View(
            $root . '/templates',
            $assets,
            new Art($assets),
            new Csrf(new ArraySessionStore()),
            new GameClock('America/New_York', '0400'),
            false,
        );

        return new AccountEmails($view, Palette::fromFile($root . '/public/assets/css/app.css'), 'https://dev.freecountrygame.com');
    }
}
