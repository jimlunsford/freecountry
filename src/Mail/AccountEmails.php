<?php

declare(strict_types=1);

namespace FreeCountry\Mail;

use FreeCountry\Design\Palette;
use FreeCountry\View\View;

/**
 * The emails the account system sends. Each is plain text plus a simple HTML version in the
 * game's colors, built from the same lines.
 *
 * Links point at app.url. No email carries a tracking pixel, a tracked link or a remote image.
 */
final class AccountEmails
{
    public function __construct(
        private readonly View $view,
        private readonly Palette $palette,
        private readonly string $baseUrl,
    ) {
    }

    public function verify(string $to, string $name, string $token): Email
    {
        return $this->build($to, 'Confirm your email for Free Country', [
            'heading' => 'Confirm your email',
            'before' => [
                sprintf('You signed up for Free Country as %s. Confirm this email address to finish.', $name),
            ],
            'button' => ['Confirm my email', $this->url('/verify?token=' . $token)],
            'after' => [
                'The link works once, for 24 hours.',
                'If you didn\'t sign up, ignore this email. Nothing happens without the link.',
            ],
        ]);
    }

    public function accountExists(string $to): Email
    {
        return $this->build($to, 'You already have a Free Country account', [
            'heading' => 'You already have an account',
            'before' => [
                'Someone tried to sign up for Free Country with this email address. It already has an account, so nothing changed.',
                'If it was you, log in instead.',
            ],
            'button' => ['Log in', $this->url('/login')],
            'after' => [
                sprintf('Forgot your password? Reset it here: %s', $this->url('/forgot')),
                'If it wasn\'t you, ignore this email. Your account is safe.',
            ],
        ]);
    }

    public function reset(string $to, string $name, string $token): Email
    {
        return $this->build($to, 'Reset your Free Country password', [
            'heading' => 'Reset your password',
            'before' => [
                sprintf('Someone asked to reset the password for %s. Pick a new one with this link.', $name),
            ],
            'button' => ['Pick a new password', $this->url('/reset?token=' . $token)],
            'after' => [
                'The link works once, for one hour.',
                'If you didn\'t ask, ignore this email. Your password stays the same.',
            ],
        ]);
    }

    public function passwordChanged(string $to, string $name): Email
    {
        return $this->build($to, 'Your Free Country password was changed', [
            'heading' => 'Your password was changed',
            'before' => [
                sprintf('The password for %s was just changed. Every device was logged out.', $name),
                'If you did this, there\'s nothing more to do.',
            ],
            'button' => ['Log in', $this->url('/login')],
            'after' => [
                sprintf('If you didn\'t, reset your password right away: %s', $this->url('/forgot')),
                'Then reply to this email so we can help.',
            ],
        ]);
    }

    /**
     * @param array{heading: string, before: list<string>, button: array{string, string}, after: list<string>} $parts
     */
    private function build(string $to, string $subject, array $parts): Email
    {
        $footer = [
            'Free Country is a free browser game from Phoenix 2:33 LLC.',
            'Questions? Reply to this email or write to ' . Email::REPLY_TO . '.',
        ];

        $text = implode("\n\n", array_merge(
            [$parts['heading']],
            $parts['before'],
            [$parts['button'][0] . ': ' . $parts['button'][1]],
            $parts['after'],
            ['--', implode("\n", $footer)],
        )) . "\n";

        $html = $this->view->render('email/layout', [
            'subject' => $subject,
            'heading' => $parts['heading'],
            'before' => $parts['before'],
            'buttonLabel' => $parts['button'][0],
            'buttonUrl' => $parts['button'][1],
            'after' => $parts['after'],
            'footer' => $footer,
            'colors' => [
                'bg' => $this->palette->hex('color-bg'),
                'surface' => $this->palette->hex('color-surface'),
                'line' => $this->palette->hex('color-line-strong'),
                'text' => $this->palette->hex('color-text'),
                'muted' => $this->palette->hex('color-text-muted'),
                'action' => $this->palette->hex('color-action'),
                'actionEdge' => $this->palette->hex('color-action-edge'),
                'link' => $this->palette->hex('color-action-text'),
            ],
        ]);

        return new Email($to, $subject, $text, $html);
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl, '/') . $path;
    }
}
