<?php

declare(strict_types=1);

namespace FreeCountry\Account;

use FreeCountry\Security\SessionStore;

/**
 * A sign-up in progress, kept in the session until the last step.
 *
 * Nothing reaches the database until the player picks a background and the account is made.
 * The password is hashed the moment it is typed, so the session never holds it in the clear.
 *
 * The steps, in order: invite code, email and password, player name, age, background.
 */
final class SignUp
{
    public const STEP_INVITE = 'invite';
    public const STEP_ACCOUNT = 'account';
    public const STEP_NAME = 'name';
    public const STEP_AGE = 'age';
    public const STEP_BACKGROUND = 'background';

    public const STEPS = [self::STEP_INVITE, self::STEP_ACCOUNT, self::STEP_NAME, self::STEP_AGE, self::STEP_BACKGROUND];

    private const KEY = 'signup';

    public function __construct(private readonly SessionStore $session)
    {
    }

    /**
     * The first step not done yet.
     */
    public function nextStep(): string
    {
        $data = $this->data();

        return match (true) {
            !is_int($data['invite_id'] ?? null) => self::STEP_INVITE,
            !is_string($data['email'] ?? null) || !is_string($data['password_hash'] ?? null) => self::STEP_ACCOUNT,
            !is_string($data['name'] ?? null) => self::STEP_NAME,
            !is_int($data['birth_month'] ?? null) || !is_int($data['birth_year'] ?? null) => self::STEP_AGE,
            default => self::STEP_BACKGROUND,
        };
    }

    /**
     * True if the player may open this step: it is done already, or it is the next one.
     */
    public function canOpen(string $step): bool
    {
        $wanted = array_search($step, self::STEPS, true);
        $next = array_search($this->nextStep(), self::STEPS, true);

        return $wanted !== false && $next !== false && $wanted <= $next;
    }

    /**
     * The step's number, counting from 1.
     */
    public static function number(string $step): int
    {
        $index = array_search($step, self::STEPS, true);

        return $index === false ? 1 : $index + 1;
    }

    public function setInvite(int $id, string $code): void
    {
        $this->put(['invite_id' => $id, 'invite_code' => $code]);
    }

    public function setAccount(string $email, string $passwordHash): void
    {
        $this->put(['email' => $email, 'password_hash' => $passwordHash]);
    }

    public function setName(string $name): void
    {
        $this->put(['name' => $name]);
    }

    public function setAge(int $month, int $year): void
    {
        $this->put(['birth_month' => $month, 'birth_year' => $year]);
    }

    /**
     * Drop one step's answers, so the player is sent back to it.
     */
    public function forget(string $step): void
    {
        $data = $this->data();
        $keys = match ($step) {
            self::STEP_INVITE => ['invite_id', 'invite_code'],
            self::STEP_ACCOUNT => ['email', 'password_hash'],
            self::STEP_NAME => ['name'],
            self::STEP_AGE => ['birth_month', 'birth_year'],
            default => [],
        };
        foreach ($keys as $key) {
            unset($data[$key]);
        }
        $this->session->set(self::KEY, $data);
    }

    /**
     * Forget the whole sign-up.
     */
    public function clear(): void
    {
        $this->session->remove(self::KEY);
    }

    public function inviteId(): ?int
    {
        return self::int($this->data()['invite_id'] ?? null);
    }

    public function inviteCode(): string
    {
        return self::string($this->data()['invite_code'] ?? null);
    }

    public function email(): string
    {
        return self::string($this->data()['email'] ?? null);
    }

    public function passwordHash(): string
    {
        return self::string($this->data()['password_hash'] ?? null);
    }

    public function name(): string
    {
        return self::string($this->data()['name'] ?? null);
    }

    public function birthMonth(): ?int
    {
        return self::int($this->data()['birth_month'] ?? null);
    }

    public function birthYear(): ?int
    {
        return self::int($this->data()['birth_year'] ?? null);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function data(): array
    {
        $data = $this->session->get(self::KEY);

        return is_array($data) ? $data : [];
    }

    /**
     * @param array<string, int|string> $values
     */
    private function put(array $values): void
    {
        $this->session->set(self::KEY, $values + $this->data());
    }

    private static function int(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
