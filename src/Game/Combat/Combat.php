<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

use FreeCountry\Game\Dice;
use FreeCountry\Game\Enemy;

/**
 * The fight engine. It starts fights and plays moves, and it never touches the database: the
 * patrol code stores what it returns.
 *
 * A round is the player's move, then the enemy's answer, unless the move ended the fight. Every
 * roll comes from the dice, in this order, so a test can script a fight:
 *
 *   Attack     to hit (1 to 100), then the swing if it hits (see CombatRules::swingRange()).
 *   Fall back  to get away (1 to 100).
 *   The enemy  to hit (1 to 100), then the swing if it hits. After a failed fall back there is
 *              no roll to hit: that hit can't miss.
 *
 * Starting a fight rolls once, for the seed that picks the log's lines. For a player who can move
 * first, the cop, it then rolls once more (1 to 100) to see if they do. When they do, the enemy
 * doesn't act in round one, whatever the move: no roll for it, and a fall back gets away without a
 * roll, since only the enemy's hit stops one. The cop's line follows the contact line in the log
 * the player reads (Fight::shownLog()).
 *
 * Aim and Take cover set up the next Attack (decision 46, see Setup): Aim for an aimed shot, cover
 * for a steady one. A new setup replaces the old one. Attack spends it, Fight it out's first Attack
 * included, and Bandage or Fall back loses it. Cover also adds its Defense against the enemy's
 * answer that round. A steady shot logs the attack lines, and the answer to cover the cover line.
 *
 * Kit works through the moves: a scope adds to an aimed shot's extra damage and a trauma kit to a
 * Bandage's heal (see Fighter). A plate carrier insert is part of the player's Defense.
 */
final class Combat
{
    /** The largest seed. */
    public const SEED_MAX = 2147483647;

    /**
     * Fight it out plays at most this many rounds in one go. Every fight ends long before: a
     * shot hits at least min_hit_percent of the time and always does damage. This only stops a
     * loop if the balance file ever breaks that.
     */
    private const FIGHT_IT_OUT_LIMIT = 500;

    public function __construct(
        private readonly CombatRules $rules,
        private readonly Dice $dice,
    ) {
    }

    public function rules(): CombatRules
    {
        return $this->rules;
    }

    /**
     * A new fight with the enemy at full health, grown to the player's level, and its contact line
     * in the log. The fight keeps the enemy's numbers from the start, and whether the player moves
     * first.
     */
    public function start(Enemy $enemy, Fighter $player, int $at): Fight
    {
        $stats = $this->rules->enemy($enemy->role, $player->level);
        $seed = $this->dice->roll(0, self::SEED_MAX);
        $firstMove = $player->firstMovePercent > 0 && $this->dice->percent($player->firstMovePercent);

        return new Fight(
            $enemy->id,
            $stats,
            $stats->health,
            0,
            Setup::None,
            FightStatus::Open,
            $seed,
            [new LogEntry(LogLine::Contact, 0, $at, $player->health)],
            $firstMove,
        );
    }

    /**
     * True when the player may pick the move now. Bandage needs health below full; every move
     * needs an open fight. Bandage with too few supplies is allowed: it heals nothing.
     */
    public function allows(Fight $fight, Move $move, Fighter $player): bool
    {
        if (!$fight->isOpen()) {
            return false;
        }

        return $move !== Move::Bandage || $player->health < $player->maxHealth;
    }

    /**
     * Play one move. Fight it out plays Attack until the fight ends.
     */
    public function play(Fight $fight, Move $move, Fighter $player, int $at): MoveResult
    {
        if (!$this->allows($fight, $move, $player)) {
            throw new \InvalidArgumentException(sprintf('%s isn\'t allowed now.', $move->label()));
        }

        if ($move !== Move::FightItOut) {
            return $this->round($fight, $move, $player, $at);
        }

        $fight = $this->withEntries($fight, [new LogEntry(LogLine::FightItOut, $fight->round + 1, $at, $player->health)]);
        $result = new MoveResult($fight, $player);
        for ($rounds = 0; $result->fight->isOpen() && $rounds < self::FIGHT_IT_OUT_LIMIT; $rounds++) {
            $result = $this->round($result->fight, Move::Attack, $result->player, $at);
        }

        return $result;
    }

    private function round(Fight $fight, Move $move, Fighter $player, int $at): MoveResult
    {
        $round = $fight->round + 1;
        // The player moved first: the enemy doesn't act this round.
        $enemyWaits = $fight->firstMove && $round === 1;
        $enemy = $fight->enemy;
        $enemyHealth = $fight->enemyHealth;
        $health = $player->health;
        $supplies = $player->supplies;
        $setup = $fight->setup;
        $defense = $player->defense;
        $status = FightStatus::Open;
        $sureHit = false;
        $log = [];
        $entry = static function (LogLine $line, ?int $dmg = null, ?int $heal = null, ?int $cost = null) use (&$log, &$health, $round, $at): void {
            $log[] = new LogEntry($line, $round, $at, $health, $dmg, $heal, $cost);
        };

        switch ($move) {
            case Move::Attack:
            case Move::FightItOut:
                // An aimed or steady shot gets its setup's bonus. A steady one logs as a plain one.
                $aimed = $setup === Setup::Aimed;
                $chance = $this->rules->hitChance($player->attack, $enemy->defense, $this->rules->hitBonus($setup));
                if ($this->dice->percent($chance)) {
                    $bonus = $this->rules->damageBonus($setup, $player->aimDamageBonus) + $player->damagePercent;
                    $dmg = $this->rules->damage($player->attack, $enemy->defense, $this->swing(), $bonus);
                    $enemyHealth = max(0, $enemyHealth - $dmg);
                    $entry($aimed ? LogLine::AimedShotHit : LogLine::AttackHit, $dmg);
                } else {
                    $entry($aimed ? LogLine::AimedShotMiss : LogLine::AttackMiss);
                }
                $setup = Setup::None;
                break;

            case Move::Aim:
                $setup = Setup::Aimed;
                $entry(LogLine::Aim);
                break;

            case Move::TakeCover:
                $setup = Setup::Steady;
                $defense += $this->rules->coverDefense;
                $entry(LogLine::TakeCover);
                break;

            case Move::Bandage:
                $setup = Setup::None;
                $cost = $this->rules->bandageCost;
                if ($supplies >= $cost) {
                    $heal = min($this->rules->bandageHeal($player->maxHealth, $player->bandageHealBonus), $player->maxHealth - $health);
                    $supplies -= $cost;
                    $health += $heal;
                    $entry(LogLine::Bandage, heal: $heal, cost: $cost);
                } else {
                    $entry(LogLine::BandageEmpty, cost: $cost);
                }
                break;

            case Move::FallBack:
                $setup = Setup::None;
                if ($enemyWaits || $this->dice->percent($this->rules->fallBackPercent)) {
                    $status = FightStatus::FellBack;
                    $entry(LogLine::FallBack);
                } else {
                    $sureHit = true;
                }
                break;
        }

        if ($enemyHealth <= 0) {
            $status = FightStatus::Won;
            $entry(LogLine::Down);
            $entry(LogLine::Win);
        } elseif ($status === FightStatus::Open && !$enemyWaits) {
            $before = $health;
            if ($sureHit || $this->dice->percent($this->rules->hitChance($enemy->attack, $defense))) {
                $dmg = $this->rules->damage($enemy->attack, $defense, $this->swing(), -$player->damageTakenPercent);
                $health = max(0, $health - $dmg);
                $entry(match (true) {
                    $sureHit => LogLine::FallBackCaught,
                    $move === Move::TakeCover => LogLine::CoverHit,
                    default => LogLine::EnemyAttack,
                }, $dmg);
            } else {
                $entry(LogLine::EnemyMiss);
            }

            $low = $this->rules->lowHealth($player->maxHealth);
            if ($health <= 0) {
                $status = FightStatus::Lost;
                $entry(LogLine::Lose);
            } elseif ($health < $low && $before >= $low) {
                $entry(LogLine::LowHealth);
            }
        }

        $next = new Fight(
            $fight->enemyId,
            $enemy,
            $enemyHealth,
            $round,
            $status === FightStatus::Open ? $setup : Setup::None,
            $status,
            $fight->seed,
            [...$fight->log, ...$log],
            $fight->firstMove,
        );

        return new MoveResult($next, $player->with($health, $supplies));
    }

    /**
     * @param list<LogEntry> $entries
     */
    private function withEntries(Fight $fight, array $entries): Fight
    {
        return new Fight(
            $fight->enemyId,
            $fight->enemy,
            $fight->enemyHealth,
            $fight->round,
            $fight->setup,
            $fight->status,
            $fight->seed,
            [...$fight->log, ...$entries],
            $fight->firstMove,
        );
    }

    private function swing(): int
    {
        [$low, $high] = $this->rules->swingRange();

        return $this->dice->roll($low, $high);
    }
}
