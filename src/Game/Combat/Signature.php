<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

use FreeCountry\Balance\Balance;
use FreeCountry\Support\SettingsException;

/**
 * A signature move with its numbers, from the signatures section of config/balance.php. A boss
 * fight copies them in when it starts, so a balance change never changes a fight that is open.
 *
 * warned-strike   On each of the boss's turns, warn_percent is the chance it warns in place of
 *                 its attack. On its next turn it strikes: a hit that can't miss, with
 *                 strike_percent of a hit's damage. Take cover on that round blocks
 *                 cover_block_percent of it, in place of cover's Defense.
 * extra-guard     The first time the boss is under below_percent of its full health on its turn, it
 *                 calls a guard in place of its attack, once a fight. Each round after, the guard
 *                 fires too, after the boss, for guard_rounds rounds: guard_damage each, a hit that
 *                 can't miss and that cover doesn't stop. Then the guard leaves.
 */
final class Signature
{
    public function __construct(
        public readonly SignatureMove $move,
        public readonly int $warnPercent = 0,
        public readonly int $strikePercent = 0,
        public readonly int $coverBlockPercent = 0,
        public readonly int $belowPercent = 0,
        public readonly int $guardDamage = 0,
        public readonly int $guardRounds = 0,
    ) {
        $problems = [];
        $at = 'signatures.' . $move->value . '.';
        if ($move === SignatureMove::WarnedStrike) {
            self::check($problems, $at . 'warn_percent', $warnPercent, 1, 100);
            self::check($problems, $at . 'strike_percent', $strikePercent, 100, 1000);
            self::check($problems, $at . 'cover_block_percent', $coverBlockPercent, 0, 100);
        } else {
            self::check($problems, $at . 'below_percent', $belowPercent, 1, 99);
            self::check($problems, $at . 'guard_damage', $guardDamage, 1, 1000);
            self::check($problems, $at . 'guard_rounds', $guardRounds, 1, 100);
        }
        if ($problems !== []) {
            throw new SettingsException("The signature move numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance, SignatureMove $move): self
    {
        $at = 'signatures.' . $move->value . '.';

        return match ($move) {
            SignatureMove::WarnedStrike => new self(
                $move,
                warnPercent: $balance->int($at . 'warn_percent'),
                strikePercent: $balance->int($at . 'strike_percent'),
                coverBlockPercent: $balance->int($at . 'cover_block_percent'),
            ),
            SignatureMove::ExtraGuard => new self(
                $move,
                belowPercent: $balance->int($at . 'below_percent'),
                guardDamage: $balance->int($at . 'guard_damage'),
                guardRounds: $balance->int($at . 'guard_rounds'),
            ),
        };
    }

    /**
     * @return array<string, int|string>
     */
    public function toArray(): array
    {
        return match ($this->move) {
            SignatureMove::WarnedStrike => [
                'move' => $this->move->value,
                'warn_percent' => $this->warnPercent,
                'strike_percent' => $this->strikePercent,
                'cover_block_percent' => $this->coverBlockPercent,
            ],
            SignatureMove::ExtraGuard => [
                'move' => $this->move->value,
                'below_percent' => $this->belowPercent,
                'guard_damage' => $this->guardDamage,
                'guard_rounds' => $this->guardRounds,
            ],
        };
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $move = is_string($data['move'] ?? null) ? SignatureMove::tryFrom($data['move']) : null;
        if ($move === null) {
            throw new \UnexpectedValueException('A stored boss fight has no known signature move.');
        }
        $int = static function (string $key) use ($data): int {
            $value = $data[$key] ?? null;
            if (!is_int($value)) {
                throw new \UnexpectedValueException(sprintf('A stored signature move has no whole number "%s".', $key));
            }

            return $value;
        };

        return match ($move) {
            SignatureMove::WarnedStrike => new self($move, warnPercent: $int('warn_percent'), strikePercent: $int('strike_percent'), coverBlockPercent: $int('cover_block_percent')),
            SignatureMove::ExtraGuard => new self($move, belowPercent: $int('below_percent'), guardDamage: $int('guard_damage'), guardRounds: $int('guard_rounds')),
        };
    }

    /**
     * True when a boss with this much of its full health left is under the guard's line.
     */
    public function underLine(int $health, int $maxHealth): bool
    {
        return $health * 100 < $maxHealth * $this->belowPercent;
    }

    /**
     * @param list<string> $problems
     */
    private static function check(array &$problems, string $key, int $value, int $min, int $max): void
    {
        if ($value < $min || $value > $max) {
            $problems[] = sprintf('%s is %d. It must be %d to %d.', $key, $value, $min, $max);
        }
    }
}
