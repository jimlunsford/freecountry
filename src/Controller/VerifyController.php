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

        return Response::html($this->view->page('account/verify', [
            'pageTitle' => 'Confirm your email',
            'valid' => $this->accounts->verifyLinkWorks($this->token(), $this->clock->now()),
        ]));
    }

    public function confirm(Request $request): Response
    {
        $player = $this->accounts->verify($this->token(), $this->clock->now());
        $this->session->remove(self::TOKEN);

        if ($player === null) {
            return Response::html($this->view->page('account/verify', [
                'pageTitle' => 'Confirm your email',
                'valid' => false,
            ]), 410);
        }

        $this->session->remove(LoginController::PENDING);
        $this->session->set(LoginController::PREFILL, $player->email);
        $this->flash->set(Flash::DONE, 'Your email is confirmed. Log in to report in.');

        return Response::redirect('/login');
    }

    private function token(): string
    {
        $token = $this->session->get(self::TOKEN);

        return is_string($token) ? $token : '';
    }
}
