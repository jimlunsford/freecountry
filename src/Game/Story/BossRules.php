<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Combat\Holdouts;
use FreeCountry\Game\Combat\Signature;
use FreeCountry\Game\Combat\SignatureMove;
use FreeCountry\Support\SettingsException;

/**
 * The boss runs' numbers from config/balance.php, by the ids config/story.php gives them: each
 * boss's own health, Attack and Defense, and what its win pays (decision 62), each run's guard share
 * (decision 66), each signature move's numbers (Signature), and the holdouts' shares after City Hall
 * (decisions 63 and 65, Holdouts).
 *
 * A boss doesn't grow with the player's level: its run opens at its level (StoryRules::runLevel()).
 * Its guards are their roles' numbers grown to the player's level, as on patrol, at the run's guard
 * share of their health and Attack, and pay nothing.
 */
final class BossRules
{
    /**
     * @param array<string, EnemyStats> $bosses By boss id: its health, Attack and Defense, and what a
     *     win pays, as its XP and supplies.
     * @param array<string, Signature> $signatures By signature move id.
     * @param array<string, int> $guardPercents By run id: the share of their health and Attack the
     *     run's guards fight at, in percent.
     */
    public function __construct(
        private readonly array $bosses,
        private readonly array $signatures,
        public readonly Holdouts $holdouts,
        private readonly array $guardPercents,
    ) {
    }

    public static function fromBalance(Balance $balance, StoryBook $book): self
    {
        $problems = [];
        $bosses = [];
        $signatures = [];
        $guardPercents = [];
        foreach ($book->runs as $run) {
            $guardPercent = $balance->int('runs.' . $run->id . '.guard_percent');
            if ($guardPercent < 1 || $guardPercent > 100) {
                $problems[] = sprintf('runs.%s.guard_percent is %d. It must be 1 to 100.', $run->id, $guardPercent);
            }
            $guardPercents[$run->id] = $guardPercent;
            $at = 'bosses.' . $run->boss . '.';
            $stats = new EnemyStats(
                $balance->int($at . 'health'),
                $balance->int($at . 'attack'),
                $balance->int($at . 'defense'),
                $balance->int($at . 'win_xp'),
                $balance->int($at . 'win_supplies'),
            );
            foreach (['health' => [$stats->health, 1], 'attack' => [$stats->attack, 0], 'defense' => [$stats->defense, 0], 'win_xp' => [$stats->xp, 0], 'win_supplies' => [$stats->supplies, 0]] as $key => [$value, $min]) {
                if ($value < $min || $value > 100000) {
                    $problems[] = sprintf('%s%s is %d. It must be %d to 100000.', $at, $key, $value, $min);
                }
            }
            $bosses[$run->boss] = $stats;
            $signatures[$run->signature->value] ??= Signature::fromBalance($balance, $run->signature);
        }
        $extra = $balance->has('bosses') ? array_diff(array_map('strval', array_keys($balance->array('bosses'))), array_keys($bosses)) : [];
        foreach ($extra as $id) {
            $problems[] = sprintf('bosses.%s: config/story.php has no run with the boss %s.', $id, $id);
        }
        foreach (array_diff(array_map('strval', array_keys($balance->array('runs'))), array_keys($guardPercents)) as $id) {
            $problems[] = sprintf('runs.%s: config/story.php has no run %s.', $id, $id);
        }
        if ($problems !== []) {
            throw new SettingsException("The boss numbers in the balance file don't work:\n" . implode("\n", $problems));
        }

        return new self($bosses, $signatures, Holdouts::fromBalance($balance), $guardPercents);
    }

    /**
     * The run's boss's numbers: health, Attack and Defense, with what a win pays as its XP and
     * supplies.
     */
    public function boss(BossRun $run): EnemyStats
    {
        return $this->bosses[$run->boss] ?? throw new \InvalidArgumentException(sprintf('No numbers for the boss %s.', $run->boss));
    }

    /**
     * The share of their health and Attack the run's guards fight at, in percent (decision 66). It
     * eases the guards so the run is won about half the time, without changing the enemies' own
     * numbers on patrol.
     */
    public function guardPercent(BossRun $run): int
    {
        return $this->guardPercents[$run->id] ?? throw new \InvalidArgumentException(sprintf('No guard share for the run %s.', $run->id));
    }

    /**
     * The run's boss's signature move, with its numbers.
     */
    public function signature(BossRun $run): Signature
    {
        return $this->signatures[$run->signature->value] ?? $this->signatureOf($run->signature);
    }

    private function signatureOf(SignatureMove $move): Signature
    {
        throw new \InvalidArgumentException(sprintf('No numbers for the signature move %s.', $move->value));
    }
}
