<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Game\Board\Tally;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\MoveResult;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Combat\Signature;
use FreeCountry\Game\Dice;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Game\PlayerStats;
use FreeCountry\Game\Story\BossRules;
use FreeCountry\Game\Story\BossRun;
use FreeCountry\Game\Story\StoryRules;

/**
 * The run simulator: a careful player plays a whole boss run (decisions 48 and 49), its two guards
 * at the run's guard share (decision 66) and then its boss, back to back, by the game's own fight
 * code. Health carries from fight to fight, Bandages work and cost supplies, Fall back is off, and
 * there is no aid station between fights. A loss in any fight ends the run.
 *
 * The careful player plays each fight as on patrol (see DaySimulator): the fight plan (FightPlan,
 * decision 46) picks Attack, Aim or Take cover against the fight's numbers, and they Bandage under
 * the low-health line, never twice in a row and never once set up. They never fall back. They learn
 * the two signature moves:
 *
 * - warned-strike: on a warned round, they Take cover, whatever else they would do.
 * - extra-guard: while the guard fires, they keep the usual bandage line. bin/simulate runs also
 *   plays them bandaging earlier, under the line plus what the guard's shots still to come will
 *   take, to show that it doesn't pay.
 *
 * They start at the run's level (StoryRules::runLevel()), at full health, in Dutch's weapon and
 * armor for the level and the best kit for it (CarefulGear, decision 44), with the boss gear of each
 * run before this one on (decision 51), carrying BANDAGES bandages' worth of supplies.
 */
final class RunSimulator
{
    /** The careful player carries this many bandages' worth of supplies into a run. */
    public const BANDAGES = 6;

    /** No fight lasts this long. It only stops a loop if the balance file ever breaks that. */
    private const ROUND_LIMIT = 1000;

    /** @var array<string, FightPlan> Fight plans by fight numbers, worked out once each. */
    private array $plans = [];

    public function __construct(
        private readonly Combat $combat,
        private readonly PlayerRules $players,
        private readonly Armory $armory,
        private readonly StoryRules $story,
        private readonly BossRules $bosses,
        private readonly Catalog $catalog,
    ) {
    }

    /**
     * Built from the balance file, rolling every die with $dice.
     */
    public static function fromBalance(Balance $balance, Catalog $catalog, Dice $dice): self
    {
        return new self(
            new Combat(CombatRules::fromBalance($balance), $dice),
            PlayerRules::fromBalance($balance),
            Armory::fromBalance($balance, $catalog),
            StoryRules::fromBalance($balance, $catalog->story()),
            BossRules::fromBalance($balance, $catalog->story()),
            $catalog,
        );
    }

    public function bosses(): BossRules
    {
        return $this->bosses;
    }

    public function story(): StoryRules
    {
        return $this->story;
    }

    /**
     * The runs, in order.
     *
     * @return list<BossRun>
     */
    public function runs(): array
    {
        return array_values($this->story->book()->runs);
    }

    /**
     * The careful player's gear for a run at a level: Dutch's weapon and armor for the level and the
     * best kit (CarefulGear), with each earlier run's boss gear on in its place when the level can
     * wear it and it adds more (decision 51).
     */
    public function loadout(BossRun $run, int $level): Loadout
    {
        $loadout = CarefulGear::loadout($this->armory, $level);
        foreach ($this->runs() as $before) {
            if ($before->id === $run->id) {
                break;
            }
            $item = $this->armory->find($before->gear);
            $worn = $item === null ? null : $loadout->in($item->slot);
            if ($item !== null && $item->wearableAt($level) && $item->attack + $item->defense > ($worn->attack ?? 0) + ($worn->defense ?? 0)) {
                $loadout = $loadout->with($item);
            }
        }

        return $loadout;
    }

    /**
     * The careful player's numbers for a run, $offset levels from the run's own level.
     */
    public function stats(BossRun $run, ?Background $background = null, int $offset = 0): PlayerStats
    {
        $level = max(1, $this->story->runLevel($run) + $offset);

        return $this->players->stats($level, $background, $this->loadout($run, $level));
    }

    /**
     * Supplies the careful player carries into a run.
     */
    public function carried(): int
    {
        return self::BANDAGES * $this->combat->rules()->bandageCost;
    }

    /**
     * $count runs from full health, each played to a win or a loss.
     */
    public function many(BossRun $run, int $count, ?Background $background = null, int $offset = 0, RunPlay $play = RunPlay::Careful): RunResults
    {
        $stats = $this->stats($run, $background, $offset);
        $wins = 0;
        $lostIn = [];
        $healthLeft = 0;
        $bandages = 0;
        $rounds = 0;
        for ($i = 0; $i < $count; $i++) {
            $outcome = $this->play($run, $stats, $stats->maxHealth, $this->carried(), $play);
            $bandages += $outcome->bandages;
            $rounds += $outcome->rounds;
            if ($outcome->lostIn === null) {
                $wins++;
                $healthLeft += $outcome->health;
            } else {
                $lostIn[$outcome->lostIn] = ($lostIn[$outcome->lostIn] ?? 0) + 1;
            }
        }

        return new RunResults($run->id, $stats->level, $play, $background, $count, $wins, $lostIn, $healthLeft, $bandages, $rounds);
    }

    /**
     * One run, from its first fight to a win or a loss, from $health with $carried supplies.
     */
    public function play(BossRun $run, PlayerStats $stats, int $health, int $carried, RunPlay $play = RunPlay::Careful): RunOutcome
    {
        $bandages = 0;
        $rounds = 0;
        $tallies = [];
        for ($fight = 0; $fight < BossRun::FIGHTS; $fight++) {
            $fighter = $stats->fighter($health, $carried);
            $enemy = null;
            if ($run->isBoss($fight)) {
                $start = $this->combat->startBoss($run->boss, $this->bosses->boss($run), $this->bosses->signature($run), $fighter, 0);
            } else {
                $enemy = $this->catalog->enemy($run->enemyOf($fight));
                $start = $this->combat->startGuard($enemy, $fighter, 0, $this->bosses->guardPercent($run));
            }

            $result = $this->fight(new MoveResult($start, $fighter), $play, $bandages);
            $health = $result->player->health;
            $carried = $result->player->supplies;
            $rounds += $result->fight->round;
            $tallies[] = Tally::fight($result->fight, $enemy);
            if ($result->fight->status !== FightStatus::Won) {
                return new RunOutcome($fight, $health, $carried, $bandages, $rounds, $tallies);
            }
        }

        return new RunOutcome(null, $health, $carried, $bandages, $rounds, $tallies);
    }

    /**
     * One fight of a run, played the careful way, with the answers to the signature moves $play
     * gives.
     */
    private function fight(MoveResult $result, RunPlay $play, int &$bandages): MoveResult
    {
        $rules = $this->combat->rules();
        $low = $rules->lowHealth($result->player->maxHealth);
        $plan = $this->plan($result->player, $result->fight->enemy);
        $bandaged = false;

        while ($result->fight->isOpen()) {
            $fight = $result->fight;
            if ($fight->round >= self::ROUND_LIMIT) {
                throw new \LogicException(sprintf('A simulated run fight ran past %d rounds. Check the boss numbers in the balance file.', self::ROUND_LIMIT));
            }

            $now = $result->player;
            $bandage = false;
            if ($fight->warned() && $play !== RunPlay::IgnoresWarnings) {
                $move = Move::TakeCover;
            } else {
                $line = $low;
                if ($play === RunPlay::EarlyBandage && $fight->boss !== null && $fight->guardLeft() > 0) {
                    $line += self::guardShot($fight->boss->signature, $now) * $fight->guardLeft();
                }
                $bandage = $fight->setup === Setup::None && !$bandaged && $now->health < $line
                    && $now->health < $now->maxHealth && $now->supplies >= $rules->bandageCost;
                $move = $bandage ? Move::Bandage : $plan->move($now->health, $fight->enemyHealth, $fight->setup);
            }

            $result = $this->combat->play($fight, $move, $now, 0);
            $bandaged = $bandage;
            $bandages += $bandage ? 1 : 0;
        }

        return $result;
    }

    /**
     * What one of the guard's shots takes from this player.
     */
    private static function guardShot(Signature $signature, Fighter $player): int
    {
        return max(1, intdiv(2 * $signature->guardDamage * (100 - $player->damageTakenPercent) + 100, 200));
    }

    /**
     * The fight plan for a player against these numbers: they aim only with a scope. Worked out once
     * for each set of fight numbers.
     */
    private function plan(Fighter $player, EnemyStats $enemy): FightPlan
    {
        $aims = $player->aimDamageBonus > 0;
        $key = implode(':', [
            $player->attack,
            $player->defense,
            $player->maxHealth,
            $player->damagePercent,
            $player->damageTakenPercent,
            $player->aimDamageBonus,
            $enemy->attack,
            $enemy->defense,
            $enemy->health,
            $aims ? 1 : 0,
        ]);

        return $this->plans[$key] ??= FightPlan::for($this->combat->rules(), $player, $enemy, $aims);
    }
}
