<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Accounts;
use FreeCountry\Clock\GameClock;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Security\SessionStore;
use FreeCountry\Support\Flash;
use FreeCountry\View\View;

/**
 * Confirming an email address: the "check your email" page, sending the link again, and the link.
 *
 * Opening a link only shows a button. The token moves into the session and out of the address
 * bar, and nothing happens until the button is pressed. Mail scanners that open every link
 * can't use one up, and the token doesn't sit in the browser's history.
 *
 * Some scanners press the button too. A used link therefore says the email is already
 * confirmed, with a Log in button, until it would have expired. No link ever logs anyone in.
 */
final class VerifyController
{
    private const TOKEN = 'verify_token';

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Accounts $accounts,
        private readonly SessionStore $session,
        private readonly Flash $flash,
    ) {
    }

    public function checkEmail(Request $request): Response
    {
        $email = $this->session->get(LoginController::PENDING);

        return Response::html($this->view->page('account/check-email', [
            'pageTitle' => 'Check your email',
            'flash' => $this->flash->take(),
            'email' => is_string($email) ? $email : '',
        ]));
    }

    public function resend(Request $request): Response
    {
        $email = $this->session->get(LoginController::PENDING);
        if (!is_string($email) || $email === '') {
            return Response::redirect('/login');
        }

        if ($this->accounts->resendVerification($email, $this->clock->now()) === Accounts::SENT) {
            $this->flash->set(Flash::DONE, 'Sent. Check your email for the newest link.');
        } else {
            $this->flash->set(Flash::ALERT, 'Too soon. Wait a minute between emails, and no more than five a day.');
        }

        return Response::redirect('/check-email');
    }

    public function show(Request $request): Response
    {
        $token = $request->queryString('token');
        if ($token !== null) {
            $this->session->set(self::TOKEN, $token);

            return Response::redirect('/verify');
        }

        return $this->linkPage($this->accounts->verifyLink($this->token(), $this->clock->now()));
    }

    public function confirm(Request $request): Response
    {
        $now = $this->clock->now();
        $token = $this->token();
        $player = $this->accounts->verify($token, $now);

        if ($player === null) {
            // Already used (perhaps by a mail scanner a moment ago), expired or never sent.
            $link = $this->accounts->verifyLink($token, $now);
            $this->session->remove(self::TOKEN);

            return $this->linkPage($link, $link === Accounts::LINK_CONFIRMED ? 200 : 410);
        }

        $this->session->remove(self::TOKEN);

        $this->session->remove(LoginController::PENDING);
        $this->session->set(LoginController::PREFILL, $player->email);
        $this->flash->set(Flash::DONE, 'Your email is confirmed. Log in to report in.');

        return Response::redirect('/login');
    }

    /**
     * @param Accounts::LINK_* $link
     */
    private function linkPage(string $link, int $status = 200): Response
    {
        return Response::html($this->view->page('account/verify', [
            'pageTitle' => match ($link) {
                Accounts::LINK_READY => 'Confirm your email',
                Accounts::LINK_CONFIRMED => 'Email confirmed',
                default => 'Link expired',
            },
            'link' => $link,
        ]), $status);
    }

    private function token(): string
    {
        $token = $this->session->get(self::TOKEN);

        return is_string($token) ? $token : '';
    }
}
