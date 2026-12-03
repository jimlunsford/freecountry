<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Accounts;
use FreeCountry\Account\Auth;
use FreeCountry\Account\EmailAddress;
use FreeCountry\Account\PasswordPolicy;
use FreeCountry\Account\Rules;
use FreeCountry\Clock\GameClock;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Security\SessionStore;
use FreeCountry\Support\Flash;
use FreeCountry\View\View;

/**
 * Forgot password: ask for a link, then pick a new password with it.
 *
 * The answer to "send me a link" reads the same whether or not the address has an account.
 * Like the confirmation link, the reset link moves its token into the session first.
 */
final class ResetController
{
    private const TOKEN = 'reset_token';

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly Accounts $accounts,
        private readonly PasswordPolicy $passwords,
        private readonly SessionStore $session,
        private readonly Flash $flash,
    ) {
    }

    public function forgot(Request $request): Response
    {
        return $this->forgotForm('', null);
    }

    public function requestLink(Request $request): Response
    {
        $email = EmailAddress::clean($request->postString('email') ?? '');
        $problem = EmailAddress::problem($email);
        if ($problem !== null) {
            return $this->forgotForm($email, $problem, 422);
        }

        if (!$this->accounts->requestReset($email, $request->ip, $this->clock->now())) {
            return $this->forgotForm($email, 'Too many reset requests from your network. Try again in an hour.', 429);
        }

        return Response::html($this->view->page('account/reset-sent', [
            'pageTitle' => 'Check your email',
            'email' => $email,
        ]));
    }

    public function show(Request $request): Response
    {
        $token = $request->queryString('token');
        if ($token !== null) {
            $this->session->set(self::TOKEN, $token);

            return Response::redirect('/reset');
        }

        $player = $this->accounts->resetPlayer($this->token(), $this->clock->now());

        return $this->resetForm($player !== null, null);
    }

    public function submit(Request $request): Response
    {
        $now = $this->clock->now();
        $token = $this->token();
        $player = $this->accounts->resetPlayer($token, $now);
        if ($player === null) {
            return $this->resetForm(false, null, 410);
        }

        $password = $request->postString('password') ?? '';
        $problem = $this->passwords->problem($password, $player->email);
        if ($problem !== null) {
            return $this->resetForm(true, $problem, 422);
        }

        $changed = $this->accounts->completeReset($token, PasswordPolicy::hash($password), $now);
        if ($changed === null) {
            return $this->resetForm(false, null, 410);
        }

        // Log out every device, this one too, then send the player to log in fresh.
        $this->auth->endEverywhere($changed->id, $request);
        $this->session->remove(self::TOKEN);
        $this->session->set(LoginController::PREFILL, $changed->email);
        $this->flash->set(Flash::DONE, 'Password changed. Every device was logged out. Log in with your new password.');

        return Response::redirect('/login');
    }

    private function forgotForm(string $email, ?string $error, int $status = 200): Response
    {
        return Response::html($this->view->page('account/forgot', [
            'pageTitle' => 'Reset your password',
            'email' => $email,
            'error' => $error,
        ]), $status);
    }

    private function resetForm(bool $valid, ?string $error, int $status = 200): Response
    {
        return Response::html($this->view->page('account/reset', [
            'pageTitle' => 'Pick a new password',
            'valid' => $valid,
            'error' => $error,
            'passwordMin' => Rules::PASSWORD_MIN,
        ]), $status);
    }

    private function token(): string
    {
        $token = $this->session->get(self::TOKEN);

        return is_string($token) ? $token : '';
    }
}
