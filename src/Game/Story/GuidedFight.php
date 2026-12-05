<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\LogEntry;
use FreeCountry\Game\Combat\LogLine;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Enemy;

/**
 * Invasion night's guided fight (decision 55). It is a real fight to look at, against a real enemy
 * at the player's level, with the real log, but it plays from a script and never rolls: the player
 * can't lose.
 *
 * Each step of the night's plan asks for one move, in order, one a round, and only that move
 * plays. The script, with the numbers from the story section of config/balance.php:
 *
 *   Attack       hits for night.attack_percent of the enemy's health, never the last of it, and the
 *                enemy answers for night.hit_percent of the player's full health.
 *   Take cover   steadies the next shot, and the enemy's answer hits the cover for
 *                night.cover_hit_percent.
 *   Bandage      from the soldier's kit: it costs nothing and puts the player back to full. The
 *                enemy misses.
 *   Aim          sets up the next shot. The enemy misses.
 *   The last     step's Attack finishes the enemy, aimed when it follows Aim.
 *
 * The player's health in the fight is the fight's own, from full: it is the last log line's, and
 * it never drops below 1. The night never touches the player's day.
 */
final class GuidedFight
{
    public function __construct(
        private readonly NightPlan $plan,
        private readonly CombatRules $rules,
        private readonly int $attackPercent,
        private readonly int $hitPercent,
        private readonly int $coverHitPercent,
    ) {
    }

    public static function from(NightPlan $plan, StoryRules $story, CombatRules $rules): self
    {
        return new self($plan, $rules, $story->nightAttackPercent, $story->nightHitPercent, $story->nightCoverHitPercent);
    }

    public function plan(): NightPlan
    {
        return $this->plan;
    }

    /**
     * The fight at its contact line: the enemy at full health, grown to the player's level, and the
     * player at full health. $seed picks the log's lines, so the same player always reads the same
     * lines.
     */
    public function start(Enemy $enemy, int $level, int $maxHealth, int $seed, int $at): Fight
    {
        $stats = $this->rules->enemy($enemy->role, $level);

        return new Fight(
            $enemy->id,
            $stats,
            $stats->health,
            0,
            Setup::None,
            FightStatus::Open,
            $seed,
            [new LogEntry(LogLine::Contact, 0, $at, $maxHealth)],
        );
    }

    /**
     * The move the fight asks for now, or null once it is over.
     */
    public function asks(Fight $fight): ?Move
    {
        return $fight->isOpen() ? $this->plan->move($fight->round) : null;
    }

    /**
     * The player's health in the fight now.
     */
    public static function health(Fight $fight): int
    {
        return ($fight->log[count($fight->log) - 1] ?? null)->hp ?? 0;
    }

    /**
     * Play the move the fight asks for. Any other move is refused.
     *
     * @param int $maxHealth The player's full health.
     */
    public function play(Fight $fight, Move $move, int $maxHealth, int $at): Fight
    {
        $asked = $this->asks($fight);
        if ($asked === null || $move !== $asked) {
            throw new \InvalidArgumentException(sprintf('The guided fight asks for %s now.', $asked === null ? 'nothing' : $asked->label()));
        }

        $round = $fight->round + 1;
        $last = $this->plan->move($round) === null;
        $health = self::health($fight);
        $enemyHealth = $fight->enemyHealth;
        $setup = $fight->setup;
        $log = [];
        $entry = static function (LogLine $line, ?int $dmg = null, ?int $heal = null, ?int $cost = null) use (&$log, &$health, $round, $at): void {
            $log[] = new LogEntry($line, $round, $at, $health, $dmg, $heal, $cost);
        };
        // The enemy's answer: a hit that never drops the player below 1, or a miss.
        $answer = static function (LogLine $line, int $hit) use (&$health, $entry): void {
            $hit = min($hit, $health - 1);
            if ($hit <= 0) {
                $entry(LogLine::EnemyMiss);

                return;
            }
            $health -= $hit;
            $entry($line, $hit);
        };

        switch ($move) {
            case Move::Attack:
                $damage = $last ? $enemyHealth : min($enemyHealth - 1, max(1, self::percentOf($fight->enemy->health, $this->attackPercent)));
                $enemyHealth -= max(0, $damage);
                $entry($setup === Setup::Aimed ? LogLine::AimedShotHit : LogLine::AttackHit, max(0, $damage));
                $setup = Setup::None;
                if (!$last) {
                    $answer(LogLine::EnemyAttack, max(1, self::percentOf($maxHealth, $this->hitPercent)));
                }
                break;

            case Move::TakeCover:
                $setup = Setup::Steady;
                $entry(LogLine::TakeCover);
                $answer(LogLine::CoverHit, self::percentOf($maxHealth, $this->coverHitPercent));
                break;

            case Move::Bandage:
                $setup = Setup::None;
                $heal = max(0, $maxHealth - $health);
                $health += $heal;
                $entry(LogLine::Bandage, heal: $heal, cost: 0);
                $entry(LogLine::EnemyMiss);
                break;

            case Move::Aim:
                $setup = Setup::Aimed;
                $entry(LogLine::Aim);
                $entry(LogLine::EnemyMiss);
                break;

            default:
                throw new \LogicException(sprintf('The guided fight has no script for %s.', $move->label()));
        }

        if ($last) {
            $entry(LogLine::Down);
        }

        return new Fight(
            $fight->enemyId,
            $fight->enemy,
            $last ? 0 : $enemyHealth,
            $round,
            $last ? Setup::None : $setup,
            $last ? FightStatus::Won : FightStatus::Open,
            $fight->seed,
            [...$fight->log, ...$log],
        );
    }

    /**
     * An amount times a percent, rounded to the nearest whole number, halves up.
     */
    private static function percentOf(int $amount, int $percent): int
    {
        return intdiv(2 * $amount * $percent + 100, 200);
    }
}
