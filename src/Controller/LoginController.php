<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Accounts;
use FreeCountry\Account\Auth;
use FreeCountry\Account\EmailAddress;
use FreeCountry\Account\LoginResult;
use FreeCountry\Clock\GameClock;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Security\SessionStore;
use FreeCountry\Support\Flash;
use FreeCountry\View\View;

/**
 * Log in by email and password, and log out.
 */
final class LoginController
{
    /** An email address to fill in on the login form, set after confirming or resetting. */
    public const PREFILL = 'login_email';

    /** The address a "check your email" page is about. */
    public const PENDING = 'pending_email';

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly Accounts $accounts,
        private readonly SessionStore $session,
        private readonly Flash $flash,
    ) {
    }

    public function show(Request $request): Response
    {
        if ($this->auth->player($request, $this->clock->now()) !== null) {
            return Response::redirect('/town');
        }

        $email = $this->session->get(self::PREFILL);
        $this->session->remove(self::PREFILL);

        return $this->form(is_string($email) ? $email : '', true, null);
    }

    public function submit(Request $request): Response
    {
        $now = $this->clock->now();
        $email = EmailAddress::clean($request->postString('email') ?? '');
        $password = $request->postString('password') ?? '';
        $remember = $request->postString('remember') === '1';

        if (EmailAddress::problem($email) !== null || $password === '') {
            return $this->form($email, $remember, 'Enter your email address and your password.', 422);
        }

        $result = $this->accounts->attemptLogin($email, $password, $request->ip, $now);

        switch ($result->status) {
            case LoginResult::WAIT:
                return $this->form($email, $remember, sprintf(
                    'Too many tries. Wait %s, then try again. Forgot your password? Reset it below.',
                    self::duration($result->waitSeconds),
                ), 429);

            case LoginResult::UNVERIFIED:
                $this->session->set(self::PENDING, $email);
                $this->flash->set(Flash::INFO, 'Confirm your email first. Open the link we sent, or send a new one below.');

                return Response::redirect('/check-email');

            case LoginResult::OK:
                if ($result->player !== null) {
                    $this->auth->login($result->player, $remember, $request, $now);

                    return Response::redirect('/town');
                }
        }

        return $this->form($email, $remember, 'That email and password don\'t match. Check them and try again.', 422);
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout($request);
        $this->flash->set(Flash::DONE, 'You\'re logged out.');

        return Response::redirect('/login');
    }

    /**
     * "45 seconds", "1 minute", "15 minutes".
     */
    public static function duration(int $seconds): string
    {
        if ($seconds < 60) {
            return sprintf('%d second%s', $seconds, $seconds === 1 ? '' : 's');
        }

        $minutes = (int) ceil($seconds / 60);

        return sprintf('%d minute%s', $minutes, $minutes === 1 ? '' : 's');
    }

    private function form(string $email, bool $remember, ?string $error, int $status = 200): Response
    {
        return Response::html($this->view->page('account/login', [
            'pageTitle' => 'Log in',
            'flash' => $this->flash->take(),
            'email' => $email,
            'remember' => $remember,
            'error' => $error,
        ]), $status);
    }
}
