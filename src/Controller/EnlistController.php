<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Accounts;
use FreeCountry\Account\AgeGate;
use FreeCountry\Account\Auth;
use FreeCountry\Account\Background;
use FreeCountry\Account\EmailAddress;
use FreeCountry\Account\PasswordPolicy;
use FreeCountry\Account\PlayerName;
use FreeCountry\Account\Players;
use FreeCountry\Account\Rules;
use FreeCountry\Account\SignUp;
use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentContract;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Http\Cookie;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Security\SessionStore;
use FreeCountry\Support\Flash;
use FreeCountry\View\View;

/**
 * Sign-up, one step per screen: invite code, email and password, player name, age, background.
 *
 * Answers wait in the session (see SignUp) until the last step makes the account. Anyone who
 * gives an age under 13 is stopped: their answers are dropped, nothing is stored, and this
 * browser is turned away from sign-up for 30 days.
 */
final class EnlistController
{
    /** Set when a browser gave an age under 13. Holds no personal information. */
    public const AGE_COOKIE = 'fc_age';

    private const AGE_SESSION = 'signup_stopped';

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly SignUp $signUp,
        private readonly Accounts $accounts,
        private readonly Players $players,
        private readonly PasswordPolicy $passwords,
        private readonly PlayerName $names,
        private readonly SessionStore $session,
        private readonly Flash $flash,
        private readonly ContentLoader $content,
        private readonly bool $secureCookies,
    ) {
    }

    public function show(Request $request): Response
    {
        if ($this->auth->player($request, $this->clock->now()) !== null) {
            return Response::redirect('/town');
        }
        if ($this->stopped($request)) {
            return $this->stopPage();
        }

        $wanted = $request->queryString('step');
        $step = $wanted !== null && $this->signUp->canOpen($wanted) ? $wanted : $this->signUp->nextStep();

        return $this->step($step, $this->saved($step), []);
    }

    public function submit(Request $request): Response
    {
        $now = $this->clock->now();
        if ($this->auth->player($request, $now) !== null) {
            return Response::redirect('/town');
        }
        if ($this->stopped($request)) {
            return $this->stopPage();
        }

        $step = $request->postString('step') ?? '';
        if (!$this->signUp->canOpen($step)) {
            return Response::redirect('/enlist');
        }

        return match ($step) {
            SignUp::STEP_INVITE => $this->submitInvite($request, $now),
            SignUp::STEP_ACCOUNT => $this->submitAccount($request),
            SignUp::STEP_NAME => $this->submitName($request),
            SignUp::STEP_AGE => $this->submitAge($request, $now),
            default => $this->submitBackground($request, $now),
        };
    }

    public function stop(Request $request): Response
    {
        return $this->stopPage();
    }

    private function submitInvite(Request $request, \DateTimeInterface $now): Response
    {
        $code = trim($request->postString('code') ?? '');
        $result = $this->accounts->checkInvite($code, $request->ip, $now);

        if ($result['id'] === null) {
            return $this->step(SignUp::STEP_INVITE, ['code' => $code], ['code' => $result['problem'] ?? 'Check the code.'], 422);
        }

        $this->signUp->setInvite($result['id'], $code);

        return Response::redirect('/enlist');
    }

    private function submitAccount(Request $request): Response
    {
        $email = EmailAddress::clean($request->postString('email') ?? '');
        $password = $request->postString('password') ?? '';

        $errors = array_filter([
            'email' => EmailAddress::problem($email),
            'password' => $this->passwords->problem($password, $email),
        ], static fn (?string $problem): bool => $problem !== null);
        if ($errors !== []) {
            // The password is never sent back to the browser.
            return $this->step(SignUp::STEP_ACCOUNT, ['email' => $email], $errors, 422);
        }

        $this->signUp->setAccount($email, PasswordPolicy::hash($password));

        return Response::redirect('/enlist');
    }

    private function submitName(Request $request): Response
    {
        $name = PlayerName::clean($request->postString('name') ?? '');
        $problem = $this->names->problem($name);
        if ($problem === null && $this->players->nameTaken($name)) {
            $problem = 'Someone already has that name. Pick another.';
        }
        if ($problem !== null) {
            return $this->step(SignUp::STEP_NAME, ['name' => $name], ['name' => $problem], 422);
        }

        $this->signUp->setName($name);

        return Response::redirect('/enlist');
    }

    private function submitAge(Request $request, \DateTimeInterface $now): Response
    {
        $month = self::number($request->postString('month'));
        $year = self::number($request->postString('year'));

        $problem = AgeGate::problem($month, $year, $now);
        if ($problem !== null || $month === null || $year === null) {
            return $this->step(
                SignUp::STEP_AGE,
                ['month' => (string) $month, 'year' => (string) $year],
                ['age' => $problem ?? 'Pick the month and year you were born.'],
                422,
            );
        }

        if (!AgeGate::oldEnough($month, $year, $now)) {
            // Store nothing. Drop every answer and turn this browser away for a while.
            $this->signUp->clear();
            $this->session->set(self::AGE_SESSION, true);

            return Response::redirect('/enlist/stop')
                ->withCookie(Cookie::set(self::AGE_COOKIE, '1', Rules::UNDER_AGE_BLOCK_SECONDS, $this->secureCookies));
        }

        $this->signUp->setAge($month, $year);

        return Response::redirect('/enlist');
    }

    private function submitBackground(Request $request, \DateTimeInterface $now): Response
    {
        $background = Background::tryFrom($request->postString('background') ?? '');
        if ($background === null) {
            return $this->step(SignUp::STEP_BACKGROUND, [], ['background' => 'Pick a background.'], 422);
        }

        $inviteId = $this->signUp->inviteId();
        $month = $this->signUp->birthMonth();
        $year = $this->signUp->birthYear();
        if ($inviteId === null || $month === null || $year === null) {
            return Response::redirect('/enlist');
        }

        $email = $this->signUp->email();
        $outcome = $this->accounts->register(
            $inviteId,
            $email,
            $this->signUp->passwordHash(),
            $this->signUp->name(),
            $month,
            $year,
            $background,
            $now,
        );

        switch ($outcome) {
            case Accounts::NAME_TAKEN:
                $this->signUp->forget(SignUp::STEP_NAME);
                $this->flash->set(Flash::ALERT, 'Someone took that name a moment ago. Pick another.');

                return Response::redirect('/enlist?step=name');

            case Accounts::INVITE_GONE:
                $this->signUp->forget(SignUp::STEP_INVITE);
                $this->flash->set(Flash::ALERT, 'That invite code was used or expired a moment ago. Enter another.');

                return Response::redirect('/enlist?step=invite');
        }

        // Registered, or the email already had an account. The player can't tell which.
        $this->signUp->clear();
        $this->session->set(LoginController::PENDING, $email);

        return Response::redirect('/check-email');
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function step(string $step, array $values, array $errors, int $status = 200): Response
    {
        $now = $this->clock->now();

        return Response::html($this->view->page('enlist/' . $step, [
            'pageTitle' => 'Enlist',
            // The birthday question stays neutral: no "Ages 13 and up" under it.
            'ageNote' => $step !== SignUp::STEP_AGE,
            'flash' => $this->flash->take(),
            'step' => $step,
            'stepNumber' => SignUp::number($step),
            'stepCount' => count(SignUp::STEPS),
            'values' => $values,
            'errors' => $errors,
            'backStep' => $this->backStep($step),
            'years' => AgeGate::years($now),
            'cards' => $step === SignUp::STEP_BACKGROUND ? $this->cards() : [],
            'passwordMin' => Rules::PASSWORD_MIN,
            'nameMin' => Rules::NAME_MIN,
            'nameMax' => Rules::NAME_MAX,
        ]), $status);
    }

    /**
     * Each background's card from the content: who the player was, then the bonus in plain words.
     * A list with more than one line shows its first.
     *
     * @return list<array{background: Background, card: string, bonus: string}>
     */
    private function cards(): array
    {
        $cards = [];
        foreach (Background::cases() as $background) {
            $cards[] = [
                'background' => $background,
                'card' => $this->content->dialogueLines(ContentContract::BACKGROUNDS, $background->value)[0],
                'bonus' => $this->content->dialogueLines(ContentContract::BACKGROUNDS, $background->value . '_bonus')[0],
            ];
        }

        return $cards;
    }

    /**
     * What the player already gave for a step, to fill the form when they go back to it.
     *
     * @return array<string, string>
     */
    private function saved(string $step): array
    {
        return match ($step) {
            SignUp::STEP_INVITE => ['code' => $this->signUp->inviteCode()],
            SignUp::STEP_ACCOUNT => ['email' => $this->signUp->email()],
            SignUp::STEP_NAME => ['name' => $this->signUp->name()],
            SignUp::STEP_AGE => [
                'month' => (string) $this->signUp->birthMonth(),
                'year' => (string) $this->signUp->birthYear(),
            ],
            default => [],
        };
    }

    private function backStep(string $step): ?string
    {
        $index = array_search($step, SignUp::STEPS, true);

        return is_int($index) && $index > 0 ? SignUp::STEPS[$index - 1] : null;
    }

    private function stopped(Request $request): bool
    {
        return $this->session->get(self::AGE_SESSION) === true
            || $request->cookie(Cookie::nameFor(self::AGE_COOKIE, $this->secureCookies)) !== null;
    }

    private function stopPage(): Response
    {
        return Response::html($this->view->page('enlist/stop', ['pageTitle' => 'Enlist']));
    }

    private static function number(?string $value): ?int
    {
        return $value !== null && ctype_digit($value) && strlen($value) <= 4 ? (int) $value : null;
    }
}
