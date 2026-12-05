<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\MoveResult;
use FreeCountry\Game\Dice;
use FreeCountry\Game\Enemy;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Game\HealingRules;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Game\PlayerStats;

/**
 * The day simulator. A careful player plays day after day, each day's patrols in one sitting with
 * no natural healing (the worst case, which the targets use), or in two sittings with natural
 * healing in the gap between them. A day ends early at a lost fight.
 *
 * run() plays at one level, wearing Dutch's weapon and armor for it, with no kit, unless told
 * otherwise, against enemies grown to that level. career() starts at level 1 and grows: a win that
 * crosses a mark levels the player up on the spot, as in the game, and they put on Dutch's next
 * tier when they reach its level. The simulators never buy gear or wear drops: they count the drops
 * a player would find, by each win's drop chance.
 *
 * Each day starts at full health, after the 0400 reset. Supplies carry over from day to day: the
 * first day starts with the starting supplies and an empty stash. Careful means:
 *
 * - Back in town before each patrol, with health under half, they heal at the aid station: to
 *   full, or as far as their supplies reach, paying from what they carry first, then the stash.
 * - Back in town, they keep a bandage reserve on hand: they stash what they carry above it, and
 *   take out what they need to make it up, as far as the stash goes. At the end of the day too.
 * - In a fight they Attack, and Bandage instead when health is under the low-health line and
 *   they carry a bandage's cost. Never twice in a row: a bandage heals less than most hits, so
 *   bandaging every round only spends supplies and puts off the end.
 * - Wearing a scope, they Aim when it ends the fight after fewer enemy attacks, on average, than
 *   shooting now (AimPlan), and then take the aimed shot, even under the low-health line: a
 *   Bandage would lose the aim. Without a scope they never aim.
 * - They never take cover: it trades their shot for a weaker enemy hit, and the fight then lasts a
 *   round longer, so it never pays, insert or not.
 * - They never fall back.
 * - At an event they take any choice, each as likely as the next.
 *
 * A loss takes what they carry. The stash is safe. A background's bonus counts wherever the game
 * counts it: in fights, at the aid station, on a win's supplies and in events. So does kit: a
 * trauma kit in every Bandage, and a radio in every patrol's event chance.
 *
 * It runs the game's own rules: the same encounter, event, fight, level and healing code the
 * screens use.
 */
final class DaySimulator
{
    /**
     * The careful player's bandage reserve: they carry this many bandages' worth of supplies on
     * patrol and stash the rest.
     */
    public const BANDAGE_RESERVE = 2;

    /**
     * No fight lasts this long. It only stops a loop if the balance file ever breaks that.
     */
    private const ROUND_LIMIT = 1000;

    private const TOTALS = [
        'lost' => 0, 'patrols' => 0, 'fights' => 0, 'wins' => 0, 'events' => 0, 'xp' => 0, 'earned' => 0, 'heals' => 0,
        'healCost' => 0, 'bandages' => 0, 'bandageCost' => 0, 'suppliesLost' => 0, 'carriedAtEnd' => 0, 'stashGrowth' => 0,
        'rounds' => 0, 'firstMoves' => 0,
    ];

    /** @var array<string, AimPlan> Aim plans by fight numbers, worked out once each. */
    private array $aimPlans = [];

    public function __construct(
        private readonly Combat $combat,
        private readonly PatrolRules $patrolRules,
        private readonly HealingRules $healing,
        private readonly PlayerRules $players,
        private readonly Armory $armory,
        private readonly Catalog $catalog,
        private readonly Dice $dice,
        private readonly int $patrolsPerDay,
        private readonly int $startingSupplies,
    ) {
    }

    /**
     * Built from the balance file, rolling every die with $dice.
     */
    public static function fromBalance(Balance $balance, Catalog $catalog, Dice $dice): self
    {
        return new self(
            new Combat(CombatRules::fromBalance($balance), $dice),
            PatrolRules::fromBalance($balance),
            HealingRules::fromBalance($balance),
            PlayerRules::fromBalance($balance),
            Armory::fromBalance($balance, $catalog),
            $catalog,
            $dice,
            $balance->int('patrol.per_day'),
            $balance->int('economy.starting_supplies'),
        );
    }

    public function players(): PlayerRules
    {
        return $this->players;
    }

    public function armory(): Armory
    {
        return $this->armory;
    }

    /**
     * Supplies the careful player carries on patrol.
     */
    public function reserve(): int
    {
        return self::BANDAGE_RESERVE * $this->combat->rules()->bandageCost;
    }

    /**
     * Play $days days in a row at one level, in this style, with a background (null for none),
     * wearing $loadout: Dutch's weapon and armor for the level, with no kit, when null. XP adds up,
     * but the level stays.
     */
    public function run(
        PlayStyle $style,
        int $days,
        Sittings $sittings = Sittings::One,
        int $level = 1,
        ?Background $background = null,
        ?Loadout $loadout = null,
    ): DayResults {
        if ($days < 1) {
            throw new \InvalidArgumentException('Play at least one day.');
        }

        $loadout ??= $this->armory->dutchLoadout($level);
        $player = new SimulatedPlayer($this->players->stats($level, $background, $loadout), $this->startingSupplies);
        $totals = self::TOTALS;
        for ($day = 0; $day < $days; $day++) {
            $this->day($style, $sittings, $player, $totals, false);
        }

        return new DayResults(
            $style,
            $sittings,
            max(1, $days),
            $totals['lost'],
            $totals['patrols'],
            $totals['fights'],
            $totals['wins'],
            $totals['events'],
            $totals['xp'],
            $totals['earned'],
            $totals['heals'],
            $totals['healCost'],
            $totals['bandages'],
            $totals['bandageCost'],
            $totals['suppliesLost'],
            $totals['carriedAtEnd'],
            $totals['stashGrowth'],
            $player->stats->level,
            $background,
            $player->stats->loadout->weapon->tier ?? 0,
            $totals['rounds'],
            $totals['firstMoves'],
            array_sum($player->drops),
        );
    }

    /**
     * One career: from level 1, day after day, until the top level or $maxDays. A win that
     * crosses a mark levels the player up on the spot, and they wear Dutch's tier for their level.
     * It counts the drops they would find in each tier.
     */
    public function career(PlayStyle $style, int $maxDays, ?Background $background = null, Sittings $sittings = Sittings::One): Career
    {
        if ($maxDays < 1) {
            throw new \InvalidArgumentException('Play at least one day.');
        }

        $player = new SimulatedPlayer($this->players->stats(1, $background, $this->armory->dutchLoadout(1)), $this->startingSupplies);
        $reached = [1 => 0];
        $totals = self::TOTALS;
        $top = $this->players->levels()->maxLevel;
        $day = 0;
        while ($day < $maxDays && $player->stats->level < $top) {
            $day++;
            $this->day($style, $sittings, $player, $totals, true);
            for ($level = 2; $level <= $player->stats->level; $level++) {
                $reached[$level] ??= $day;
            }
        }

        return new Career($style, $background, $reached, $day, $totals['xp'], $totals['lost'], $player->drops);
    }

    /**
     * @param array<string, int> $totals Added to.
     * @param bool $grows True when a win that crosses a mark levels the player up.
     */
    private function day(PlayStyle $style, Sittings $sittings, SimulatedPlayer $player, array &$totals, bool $grows): void
    {
        $stashedBefore = $player->stashed;
        $player->health = $player->stats->maxHealth;
        $secondSitting = $sittings->secondStartsAt($this->patrolsPerDay);
        $bonuses = $this->players->bonuses();
        $background = $player->stats->background;

        for ($patrol = 1; $patrol <= $this->patrolsPerDay; $patrol++) {
            if ($patrol === $secondSitting) {
                $maxHealth = $player->stats->maxHealth;
                $player->health = min($maxHealth, $player->health + $this->healing->naturalHealing(Sittings::GAP_MINUTES * 60, $maxHealth));
            }
            $this->inTown($player, $totals);

            $totals['patrols']++;
            $risk = $style->risk($patrol);
            $radio = $player->stats->loadout->kitBonus(KitKind::Radio);
            $encounter = $this->patrolRules->encounter($risk, $this->catalog, $this->dice, $radio);
            $enemy = $encounter->enemy;
            if ($encounter->event !== null) {
                $totals['events']++;
                $choice = $this->patrolRules->choose($this->dice->one($encounter->event->choices), $this->dice);
                if ($choice->outcome->fight === null) {
                    $changes = $this->patrolRules->apply($choice->outcome, $risk, $player->health, $player->stats->maxHealth, $player->carried);
                    $player->health += $changes->health;
                    $player->carried += $changes->supplies;
                    $totals['earned'] += max(0, $changes->supplies);
                    $totals['suppliesLost'] += max(0, -$changes->supplies);
                    continue;
                }
                $enemy = $this->catalog->enemy($choice->outcome->fight);
            }
            if ($enemy === null) {
                throw new \LogicException('A patrol ran into neither an event nor an enemy.');
            }

            $totals['fights']++;
            $result = $this->fight($enemy, $player->stats->fighter($player->health, $player->carried), $totals);
            $player->health = $result->player->health;
            $player->carried = $result->player->supplies;
            if ($result->fight->status !== FightStatus::Won) {
                $totals['lost']++;
                $totals['suppliesLost'] += $player->carried;
                $player->carried = 0;
                $totals['stashGrowth'] += $player->stashed - $stashedBefore;

                return;
            }

            $reward = $this->patrolRules->reward($result->fight->enemy, $risk, $bonuses->suppliesPercent($background));
            $totals['wins']++;
            $totals['xp'] += $reward->xp;
            $totals['earned'] += $reward->supplies;
            $player->carried += $reward->supplies;
            $player->xp += $reward->xp;
            if ($grows) {
                $this->levelUp($player);
            }
            // The drop a win would bring, at the tier for the level after it: its chance, so the count
            // is exact and no die is rolled.
            $tier = $this->armory->rules()->tier($player->stats->level);
            $player->drops[$tier] = ($player->drops[$tier] ?? 0.0) + $this->armory->rules()->dropChance($risk);
        }

        $this->keepReserve($player);
        $totals['carriedAtEnd'] += $player->carried;
        $totals['stashGrowth'] += $player->stashed - $stashedBefore;
    }

    /**
     * Level the player up when their XP has crossed a mark: full health grows, and current health
     * by the same amount.
     */
    private function levelUp(SimulatedPlayer $player): void
    {
        $level = $this->players->levels()->level($player->xp);
        if ($level <= $player->stats->level) {
            return;
        }

        $stats = $this->players->stats($level, $player->stats->background, $this->armory->dutchLoadout($level));
        $player->health = min($stats->maxHealth, $player->health + $stats->maxHealth - $player->stats->maxHealth);
        $player->stats = $stats;
    }

    /**
     * Back in town: heal under half health, then keep the bandage reserve on hand.
     *
     * @param array<string, int> $totals Added to.
     */
    private function inTown(SimulatedPlayer $player, array &$totals): void
    {
        $maxHealth = $player->stats->maxHealth;
        if ($player->health * 2 < $maxHealth) {
            $heal = $this->healing->aidStationHeal(
                $maxHealth - $player->health,
                $maxHealth,
                $player->carried,
                $player->stashed,
                $this->players->bonuses()->healPercent($player->stats->background),
            );
            if ($heal->health > 0) {
                $player->health += $heal->health;
                $player->carried -= $heal->fromCarried;
                $player->stashed -= $heal->fromStash;
                $totals['heals']++;
                $totals['healCost'] += $heal->cost;
            }
        }

        $this->keepReserve($player);
    }

    /**
     * Stash what is carried above the bandage reserve, or take out what it is short, as far as
     * the stash goes.
     */
    private function keepReserve(SimulatedPlayer $player): void
    {
        $toStash = $player->carried - $this->reserve();
        if ($toStash < 0) {
            $toStash = -min(-$toStash, $player->stashed);
        }

        $player->carried -= $toStash;
        $player->stashed += $toStash;
    }

    /**
     * One fight, played the careful way.
     *
     * @param array<string, int> $totals Added to.
     */
    private function fight(Enemy $enemy, Fighter $player, array &$totals): MoveResult
    {
        $rules = $this->combat->rules();
        $low = $rules->lowHealth($player->maxHealth);
        $result = new MoveResult($this->combat->start($enemy, $player, 0), $player);
        $totals['firstMoves'] += $result->fight->firstMove ? 1 : 0;
        $plan = $this->aimPlan($player, $result->fight->enemy);
        $bandaged = false;

        while ($result->fight->isOpen()) {
            if ($result->fight->round >= self::ROUND_LIMIT) {
                throw new \LogicException(sprintf('A simulated fight ran past %d rounds. Check the fight numbers in the balance file.', self::ROUND_LIMIT));
            }

            $now = $result->player;
            // Once aimed, they take the shot: a Bandage would lose the aim.
            $bandage = !$result->fight->aimed && !$bandaged && $now->health < $low && $now->supplies >= $rules->bandageCost;
            $move = match (true) {
                $bandage => Move::Bandage,
                $plan !== null && !$result->fight->aimed && $plan->aimsAt($result->fight->enemyHealth) => Move::Aim,
                default => Move::Attack,
            };
            $result = $this->combat->play($result->fight, $move, $now, 0);
            $bandaged = $bandage;
            $totals['bandages'] += $bandage ? 1 : 0;
            $totals['bandageCost'] += $bandage ? $now->supplies - $result->player->supplies : 0;
        }
        $totals['rounds'] += $result->fight->round;

        return $result;
    }

    /**
     * The aim plan for a player wearing a scope against an enemy, or null without a scope. Worked
     * out once for each set of fight numbers.
     */
    private function aimPlan(Fighter $player, EnemyStats $enemy): ?AimPlan
    {
        if ($player->aimDamageBonus <= 0) {
            return null;
        }
        $key = implode(':', [$player->attack, $player->damagePercent, $player->aimDamageBonus, $enemy->defense, $enemy->health]);

        return $this->aimPlans[$key] ??= AimPlan::for(
            $this->combat->rules(),
            $player->attack,
            $player->damagePercent,
            $player->aimDamageBonus,
            $enemy->defense,
            $enemy->health,
        );
    }
}
