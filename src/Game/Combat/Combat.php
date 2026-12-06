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
 *
 * A boss run's fights have Fall back off (decision 49). A boss fight has Fight it out off too
 * (decision 67): it plays Attack every round, so it would never answer the signature move. A boss
 * fight has the boss's numbers, not a role's grown to the player's level, and its signature move
 * (see Signature). Its turn rolls in this order:
 *
 *   warned-strike  The strike, when the boss warned on its last turn: the swing only, since the
 *                  strike can't miss. Otherwise the chance to warn (1 to 100), unless the dev tools
 *                  made this turn the signature move, and then, if it doesn't warn, its attack as
 *                  any enemy's. A warning takes the place of the attack.
 *   extra-guard    No roll for the call: the first turn the boss is under its line, it calls its
 *                  guard in place of its attack. The guard's shots roll nothing either: each does
 *                  the guard's damage, less the firefighter's share, and cover doesn't stop it.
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
     * first. A holdout comes at the holdouts' share of its numbers.
     */
    public function start(Enemy $enemy, Fighter $player, int $at, ?Holdouts $holdouts = null): Fight
    {
        $stats = $this->rules->enemy($enemy->role, $player->level);
        if ($holdouts !== null) {
            $stats = $holdouts->weaken($stats);
        }

        return $this->open($enemy->id, $stats, $player, $at, false, $holdouts !== null, null);
    }

    /**
     * A boss run's guard fight: the enemy grown to the player's level, as on patrol, at the run's
     * guard share of its health and Attack, $percent (decision 66, BossRules::guardPercent()), with
     * Fall back off (decision 49).
     */
    public function startGuard(Enemy $enemy, Fighter $player, int $at, int $percent): Fight
    {
        return $this->open($enemy->id, $this->rules->enemy($enemy->role, $player->level)->share($percent), $player, $at, true, false, null);
    }

    /**
     * A new boss fight: the boss at full health with its own numbers, not grown, its signature
     * move, and Fall back and Fight it out off. $force makes the boss's first turn its signature
     * move.
     */
    public function startBoss(string $bossId, EnemyStats $stats, Signature $signature, Fighter $player, int $at, bool $force = false): Fight
    {
        return $this->open($bossId, $stats, $player, $at, true, false, new BossTurns($signature, force: $force));
    }

    /**
     * True when the player may pick the move now. Bandage needs health below full, Fall back a
     * fight that allows it, and Fight it out a fight that isn't a boss's (decision 67); every move
     * needs an open fight. Bandage with too few supplies is allowed: it heals nothing.
     */
    public function allows(Fight $fight, Move $move, Fighter $player): bool
    {
        if (!$fight->isOpen()) {
            return false;
        }

        return match ($move) {
            Move::Bandage => $player->health < $player->maxHealth,
            Move::FallBack => !$fight->noFallBack,
            Move::FightItOut => $fight->boss === null,
            default => true,
        };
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

        $boss = $fight->boss;
        if ($enemyHealth <= 0) {
            $status = FightStatus::Won;
            $entry(LogLine::Down);
            $entry(LogLine::Win);
        } elseif ($status === FightStatus::Open && !$enemyWaits) {
            $before = $health;
            $turn = $boss === null || $sureHit ? null : $this->signatureTurn($boss, $enemyHealth, $enemy->health);
            if ($turn === LogLine::Warning) {
                // The warning takes the place of the boss's attack. The strike comes on its next turn.
                $entry(LogLine::Warning);
                $boss = $boss->with(warned: true, force: false);
            } elseif ($turn === LogLine::StrikeOpen) {
                // The strike can't miss. Cover blocks its own share of it, in place of cover's Defense.
                $dmg = $this->rules->damage($enemy->attack, $player->defense, $this->swing(), $boss->signature->strikePercent - 100 - $player->damageTakenPercent);
                $inCover = $move === Move::TakeCover;
                if ($inCover) {
                    $dmg = max(1, intdiv(2 * $dmg * (100 - $boss->signature->coverBlockPercent) + 100, 200));
                }
                $health = max(0, $health - $dmg);
                $entry($inCover ? LogLine::StrikeCover : LogLine::StrikeOpen, $dmg);
                $boss = $boss->with(warned: false);
            } elseif ($turn === LogLine::GuardCall) {
                // The call takes the place of the boss's attack. The guard fires from the next round.
                $entry(LogLine::GuardCall);
                $boss = $boss->with(guardCalled: true, guardLeft: $boss->signature->guardRounds, force: false);
            } elseif ($sureHit || $this->dice->percent($this->rules->hitChance($enemy->attack, $defense))) {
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

            // The boss's guard fires after the boss, from the round after the call, then leaves.
            if ($boss !== null && $boss->guardHere() && $turn !== LogLine::GuardCall && $health > 0) {
                $dmg = max(1, intdiv(2 * $boss->signature->guardDamage * (100 - $player->damageTakenPercent) + 100, 200));
                $health = max(0, $health - $dmg);
                $entry(LogLine::GuardFires, $dmg);
                $boss = $boss->with(guardLeft: $boss->guardLeft - 1);
                if (!$boss->guardHere() && $health > 0) {
                    $entry(LogLine::GuardLeaves);
                }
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
            $fight->noFallBack,
            $fight->holdout,
            $boss,
        );

        return new MoveResult($next, $player->with($health, $supplies));
    }

    /**
     * What the boss's signature move does on this turn, if anything: the warning, the strike
     * (StrikeOpen, for in the open or in cover) or the guard's call. Null when the boss attacks as
     * any enemy does. The warning's roll is the only one.
     */
    private function signatureTurn(BossTurns $boss, int $health, int $maxHealth): ?LogLine
    {
        return match ($boss->move()) {
            SignatureMove::WarnedStrike => match (true) {
                $boss->warned => LogLine::StrikeOpen,
                $boss->force || $this->dice->percent($boss->signature->warnPercent) => LogLine::Warning,
                default => null,
            },
            SignatureMove::ExtraGuard => !$boss->guardCalled && ($boss->force || $boss->signature->underLine($health, $maxHealth))
                ? LogLine::GuardCall
                : null,
        };
    }

    /**
     * A new fight's first state, with the seed rolled, then whether the player moves first.
     */
    private function open(string $enemyId, EnemyStats $stats, Fighter $player, int $at, bool $noFallBack, bool $holdout, ?BossTurns $boss): Fight
    {
        $seed = $this->dice->roll(0, self::SEED_MAX);
        $firstMove = $player->firstMovePercent > 0 && $this->dice->percent($player->firstMovePercent);

        return new Fight(
            $enemyId,
            $stats,
            $stats->health,
            0,
            Setup::None,
            FightStatus::Open,
            $seed,
            [new LogEntry(LogLine::Contact, 0, $at, $player->health)],
            $firstMove,
            $noFallBack,
            $holdout,
            $boss,
        );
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
            $fight->noFallBack,
            $fight->holdout,
            $fight->boss,
        );
    }

    private function swing(): int
    {
        [$low, $high] = $this->rules->swingRange();

        return $this->dice->roll($low, $high);
    }
}
