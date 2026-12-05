<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\Setup;

/**
 * The day simulator's careful player's moves in a fight, short of a Bandage: when to Attack, when
 * to Aim and when to Take cover, at each health of theirs and of the enemy's, with each setup
 * (decision 46). It takes the place of prompt 3's aim plan, and is worked out the same way.
 *
 * It is worked out once for a fight's numbers, from the lowest healths up, every swing weighed the
 * same: for each state, the value of each move, and the plan picks the highest. Ties go to Attack.
 * A state's value is the health the player can expect to have left when the fight ends, with a loss
 * counted as LOSS_PERCENT of full health below nothing. So a careful player gives up a little
 * health on average to stay out of a loss, and the plan grows more careful as their health falls:
 *
 * - Aim, the risky setup, takes the enemy's answer in full for a big bonus. It pays when the
 *   aimed shot saves a round later and the answer can't end the fight.
 * - Take cover, the safe setup, blocks most of the answer for a smaller bonus. It pays when the
 *   player is hurt and the answer could end the fight.
 * - Attack pays the rest of the time: it ends the fight soonest.
 *
 * The plan leaves out Bandage: the careful player bandages by their own rule (see DaySimulator),
 * and the plan picks every other move. It leaves out the cop's first move too, as the aim plan did.
 * Without a scope, the careful player never aims, as before.
 */
final class FightPlan
{
    /**
     * A loss counts as this percent of full health below nothing, on top of the health the fight
     * took. A loss ends the careful player's day and takes what they carry, so it costs more than
     * the health. At 0 the plan would only save health on average. At 200 the careful player takes
     * cover more often, and Quiet's level 1 days lost came down further toward the target's floor.
     */
    public const LOSS_PERCENT = 100;

    private const ATTACK = 0;
    private const AIM = 1;
    private const COVER = 2;

    /** Policy iteration settles in two or three rounds. This only stops a loop that never would. */
    private const MAX_ROUNDS = 20;

    /**
     * @param string $moves One byte for each state of health and enemy health, enemy health first:
     *     the move with no setup (0 Attack, 1 Aim, 2 Take cover), plus 3 when aimed means Take
     *     cover, plus 6 when steady means Aim.
     */
    private function __construct(
        private readonly string $moves,
        private readonly int $maxHealth,
        private readonly int $enemyHealth,
    ) {
    }

    /**
     * The plan for this player against this enemy, from full health down.
     *
     * @param bool $aims False when the player never aims: they wear no scope.
     * @param bool $covers False when the player never takes cover.
     */
    public static function for(CombatRules $rules, Fighter $player, EnemyStats $enemy, bool $aims = true, bool $covers = true): self
    {
        $maxHealth = max(1, $player->maxHealth);
        $enemyMax = max(1, $enemy->health);
        $loss = -$maxHealth * self::LOSS_PERCENT / 100;

        // The player's shot with each setup, by Setup::cases() order (none, aimed, steady): its
        // chance to hit and its damage. Then the enemy's answer, in full and under cover.
        $hit = [];
        $damage = [];
        foreach (Setup::cases() as $setup) {
            $hit[] = $rules->hitChance($player->attack, $enemy->defense, $rules->hitBonus($setup)) / 100;
            $damage[] = self::spread($rules, $player->attack, $enemy->defense, $rules->damageBonus($setup, $player->aimDamageBonus) + $player->damagePercent);
        }
        $answerHit = $rules->hitChance($enemy->attack, $player->defense) / 100;
        $answer = self::spread($rules, $enemy->attack, $player->defense, -$player->damageTakenPercent);
        $coverDefense = $player->defense + $rules->coverDefense;
        $coverHit = $rules->hitChance($enemy->attack, $coverDefense) / 100;
        $covered = self::spread($rules, $enemy->attack, $coverDefense, -$player->damageTakenPercent);

        // The moves each setup can choose from. Aim isn't played when aimed, nor cover when steady:
        // either only loses a round.
        $choices = [
            [self::ATTACK, ...($aims ? [self::AIM] : []), ...($covers ? [self::COVER] : [])],
            [self::ATTACK, ...($covers ? [self::COVER] : [])],
            [self::ATTACK, ...($aims ? [self::AIM] : [])],
        ];

        // $waiting[$e][$h]: the value of a state with no setup, before the enemy's answer.
        $waiting = [];
        $moves = '';
        for ($e = 1; $e <= $enemyMax; $e++) {
            // This enemy health's values so far, by the player's health, for each setup.
            $none = [];
            $aimed = [];
            $steady = [];
            /** @var array<int, float> $waitingRow Keyed by the player's health, 1 to full. */
            $waitingRow = [];
            for ($h = 1; $h <= $maxHealth; $h++) {
                // The enemy's answer: in full, leading to no setup or to an aim, and under cover.
                $answerNone = 0.0;
                $answerAimed = 0.0;
                foreach ($answer as [$d, $chance]) {
                    if ($d >= $h) {
                        $answerNone += $chance * $loss;
                        $answerAimed += $chance * $loss;
                    } else {
                        $answerNone += $chance * $none[$h - $d];
                        $answerAimed += $chance * $aimed[$h - $d];
                    }
                }
                $answerNone *= $answerHit;
                $answerAimed *= $answerHit;
                $answerCovered = 0.0;
                foreach ($covered as [$d, $chance]) {
                    $answerCovered += $chance * ($d >= $h ? $loss : $steady[$h - $d]);
                }
                $answerCovered *= $coverHit;

                // Each shot: what it brings, and the share that comes back to this state with no
                // setup, a miss the enemy answers with a miss.
                $shotValue = [];
                $shotStays = [];
                foreach ($hit as $i => $p) {
                    $onHit = 0.0;
                    foreach ($damage[$i] as [$x, $chance]) {
                        $onHit += $chance * ($x >= $e ? $h : $waiting[$e - $x][$h]);
                    }
                    $shotValue[] = (1 - $p) * $answerNone + $p * $onHit;
                    $shotStays[] = (1 - $p) * (1 - $answerHit);
                }

                [$valueNone, $valueAimed, $valueSteady, $code] = self::best(
                    $shotValue,
                    $shotStays,
                    1 - $answerHit,
                    $answerAimed,
                    1 - $coverHit,
                    $answerCovered,
                    $choices,
                );
                $none[$h] = $valueNone;
                $aimed[$h] = $valueAimed;
                $steady[$h] = $valueSteady;
                $waitingRow[$h] = (1 - $answerHit) * $valueNone + $answerNone;
                $moves .= chr($code);
            }
            $waiting[$e] = $waitingRow;
        }

        return new self($moves, $maxHealth, $enemyMax);
    }

    /**
     * The move at this health of the player's and the enemy's, with this setup: Attack, Aim or
     * Take cover.
     */
    public function move(int $health, int $enemyHealth, Setup $setup): Move
    {
        if ($health < 1 || $enemyHealth < 1) {
            return Move::Attack;
        }

        $at = (min($enemyHealth, $this->enemyHealth) - 1) * $this->maxHealth + min($health, $this->maxHealth) - 1;
        $code = ord($this->moves[$at] ?? "\0");

        return match ($setup) {
            Setup::None => match ($code % 3) {
                self::AIM => Move::Aim,
                self::COVER => Move::TakeCover,
                default => Move::Attack,
            },
            Setup::Aimed => intdiv($code, 3) % 2 === 1 ? Move::TakeCover : Move::Attack,
            Setup::Steady => intdiv($code, 6) === 1 ? Move::Aim : Move::Attack,
        };
    }

    /**
     * The best move at each setup for one state, and the state's values. Each move's value is a
     * share of one setup's value at this same state, plus what it brings otherwise:
     *
     *   Attack      $shotStays x the value with no setup, plus $shotValue, both for the setup.
     *   Aim         $aimStays x the value when aimed, plus $aimValue.
     *   Take cover  $coverStays x the value when steady, plus $coverValue.
     *
     * It is worked out by policy iteration, starting from Attack at every setup.
     *
     * @param list<float> $shotValue By setup, in Setup::cases() order.
     * @param list<float> $shotStays By setup.
     * @param list<list<int>> $choices The moves each setup can choose from.
     * @return array{float, float, float, int} The values with no setup, aimed and steady, and the
     *     moves' byte (see the constructor).
     */
    private static function best(
        array $shotValue,
        array $shotStays,
        float $aimStays,
        float $aimValue,
        float $coverStays,
        float $coverValue,
        array $choices,
    ): array {
        $policy = [self::ATTACK, self::ATTACK, self::ATTACK];
        // Attack at every setup: a miss the enemy answers with a miss comes back with no setup.
        $plain = $shotValue[0] / (1 - $shotStays[0]);
        $values = [$plain, $shotStays[1] * $plain + $shotValue[1], $shotStays[2] * $plain + $shotValue[2]];

        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $changed = false;
            foreach ($choices as $i => $moves) {
                $best = self::worth($policy[$i], $i, $values, $shotValue, $shotStays, $aimStays, $aimValue, $coverStays, $coverValue);
                foreach ($moves as $move) {
                    $worth = self::worth($move, $i, $values, $shotValue, $shotStays, $aimStays, $aimValue, $coverStays, $coverValue);
                    if ($worth > $best + 1e-9 * (1 + abs($best))) {
                        $best = $worth;
                        $policy[$i] = $move;
                        $changed = true;
                    }
                }
            }
            if (!$changed) {
                break;
            }

            $shares = [];
            $targets = [];
            $numbers = [];
            foreach ($policy as $i => $move) {
                [$shares[$i], $targets[$i], $numbers[$i]] = match ($move) {
                    self::AIM => [$aimStays, 1, $aimValue],
                    self::COVER => [$coverStays, 2, $coverValue],
                    default => [$shotStays[$i], 0, $shotValue[$i]],
                };
            }
            $values = self::solve($shares, $targets, $numbers);
        }

        $code = $policy[0] + ($policy[1] === self::COVER ? 3 : 0) + ($policy[2] === self::AIM ? 6 : 0);

        return [$values[0], $values[1], $values[2], $code];
    }

    /**
     * A move's value at a setup, given the state's values.
     *
     * @param array{float, float, float} $values
     * @param list<float> $shotValue
     * @param list<float> $shotStays
     */
    private static function worth(
        int $move,
        int $setup,
        array $values,
        array $shotValue,
        array $shotStays,
        float $aimStays,
        float $aimValue,
        float $coverStays,
        float $coverValue,
    ): float {
        return match ($move) {
            self::AIM => $aimStays * $values[1] + $aimValue,
            self::COVER => $coverStays * $values[2] + $coverValue,
            default => $shotStays[$setup] * $values[0] + $shotValue[$setup],
        };
    }

    /**
     * Solve three values, each a share of one of them plus a number:
     * value[i] = share[i] x value[target[i]] + number[i]. Every share is under 1, so there is one
     * answer, found by elimination.
     *
     * @param array<int, float> $shares Keyed 0 to 2.
     * @param array<int, int> $targets Keyed 0 to 2, each 0 to 2.
     * @param array<int, float> $numbers Keyed 0 to 2.
     * @return array{float, float, float}
     */
    private static function solve(array $shares, array $targets, array $numbers): array
    {
        $a = [[1.0, 0.0, 0.0], [0.0, 1.0, 0.0], [0.0, 0.0, 1.0]];
        $b = [0.0, 0.0, 0.0];
        for ($i = 0; $i < 3; $i++) {
            $a[$i][$targets[$i] ?? 0] -= $shares[$i] ?? 0.0;
            $b[$i] = $numbers[$i] ?? 0.0;
        }

        // Each row's own number outweighs the rest of it, so no row needs swapping.
        for ($i = 0; $i < 3; $i++) {
            for ($j = $i + 1; $j < 3; $j++) {
                $factor = $a[$j][$i] / $a[$i][$i];
                for ($k = $i; $k < 3; $k++) {
                    $a[$j][$k] -= $factor * $a[$i][$k];
                }
                $b[$j] -= $factor * $b[$i];
            }
        }
        $x = [0.0, 0.0, 0.0];
        for ($i = 2; $i >= 0; $i--) {
            $sum = $b[$i];
            for ($k = $i + 1; $k < 3; $k++) {
                $sum -= $a[$i][$k] * $x[$k];
            }
            $x[$i] = $sum / $a[$i][$i];
        }

        return $x;
    }

    /**
     * A hit's damage at every swing, each swing as likely as the next: each damage and its chance.
     *
     * @return list<array{int, float}>
     */
    private static function spread(CombatRules $rules, int $attack, int $defense, int $bonusPercent): array
    {
        [$low, $high] = $rules->swingRange();
        $counts = [];
        for ($swing = $low; $swing <= $high; $swing++) {
            $damage = $rules->damage($attack, $defense, $swing, $bonusPercent);
            $counts[$damage] = ($counts[$damage] ?? 0) + 1;
        }

        $swings = $high - $low + 1;
        $spread = [];
        foreach ($counts as $damage => $count) {
            $spread[] = [$damage, $count / $swings];
        }

        return $spread;
    }
}
