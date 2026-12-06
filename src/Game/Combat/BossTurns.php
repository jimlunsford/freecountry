<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * A boss fight's signature move and where it stands: whether the boss warned on its last turn and
 * strikes on its next, whether it called its guard and for how many more rounds the guard fires,
 * and whether the dev tools made its next turn the signature move. Stored with the fight.
 */
final class BossTurns
{
    /**
     * @param bool $warned The boss warned on its last turn: it strikes on its next.
     * @param bool $guardCalled The boss called its guard. Once a fight.
     * @param int $guardLeft The rounds the guard still fires. 0 before it comes and after it leaves.
     * @param bool $force The dev tools made the boss's next turn its signature move.
     */
    public function __construct(
        public readonly Signature $signature,
        public readonly bool $warned = false,
        public readonly bool $guardCalled = false,
        public readonly int $guardLeft = 0,
        public readonly bool $force = false,
    ) {
    }

    public function move(): SignatureMove
    {
        return $this->signature->move;
    }

    public function with(?bool $warned = null, ?bool $guardCalled = null, ?int $guardLeft = null, ?bool $force = null): self
    {
        return new self(
            $this->signature,
            $warned ?? $this->warned,
            $guardCalled ?? $this->guardCalled,
            $guardLeft ?? $this->guardLeft,
            $force ?? $this->force,
        );
    }

    /**
     * True while the guard is in the fight.
     */
    public function guardHere(): bool
    {
        return $this->guardLeft > 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'signature' => $this->signature->toArray(),
            'warned' => $this->warned,
            'guard_called' => $this->guardCalled,
            'guard_left' => $this->guardLeft,
            'force' => $this->force,
        ];
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $signature = $data['signature'] ?? null;
        $warned = $data['warned'] ?? null;
        $called = $data['guard_called'] ?? null;
        $left = $data['guard_left'] ?? null;
        $force = $data['force'] ?? null;
        if (!is_array($signature) || !is_bool($warned) || !is_bool($called) || !is_int($left) || $left < 0 || !is_bool($force)) {
            throw new \UnexpectedValueException('A stored boss fight is missing a field.');
        }

        return new self(Signature::fromArray($signature), $warned, $called, $left, $force);
    }
}
