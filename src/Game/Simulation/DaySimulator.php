<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\MoveResult;
use FreeCountry\Game\Dice;
use FreeCountry\Game\Enemy;
use FreeCountry\Game\HealingRules;
use FreeCountry\Game\Patrol\PatrolRules;

/**
 * The day simulator. A careful player plays day after day, each day's patrols in one sitting with
 * no natural healing (the worst case, which the targets use), or in two sittings with natural
 * healing in the gap between them. A day ends early at a lost fight.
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
 * - They never fall back.
 * - At an event they take any choice, each as likely as the next.
 *
 * A loss takes what they carry. The stash is safe.
 *
 * It runs the game's own rules: the same encounter, event, fight and healing code the screens use.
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
    ];

    public function __construct(
        private readonly Combat $combat,
        private readonly PatrolRules $patrolRules,
        private readonly HealingRules $healing,
        private readonly Catalog $catalog,
        private readonly Dice $dice,
        private readonly int $maxHealth,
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
            $catalog,
            $dice,
            $balance->int('player.max_health'),
            $balance->int('patrol.per_day'),
            $balance->int('economy.starting_supplies'),
        );
    }

    /**
     * Supplies the careful player carries on patrol.
     */
    public function reserve(): int
    {
        return self::BANDAGE_RESERVE * $this->combat->rules()->bandageCost;
    }

    /**
     * Play $days days in a row in this style.
     */
    public function run(PlayStyle $style, int $days, Sittings $sittings = Sittings::One): DayResults
    {
        if ($days < 1) {
            throw new \InvalidArgumentException('Play at least one day.');
        }

        $totals = self::TOTALS;
        $carried = $this->startingSupplies;
        $stashed = 0;
        for ($day = 0; $day < $days; $day++) {
            $stashedBefore = $stashed;
            $this->day($style, $sittings, $carried, $stashed, $totals);
            $totals['carriedAtEnd'] += $carried;
            $totals['stashGrowth'] += $stashed - $stashedBefore;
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
        );
    }

    /**
     * @param array<string, int> $totals Added to.
     */
    private function day(PlayStyle $style, Sittings $sittings, int &$carried, int &$stashed, array &$totals): void
    {
        $health = $this->maxHealth;
        $secondSitting = $sittings->secondStartsAt($this->patrolsPerDay);

        for ($patrol = 1; $patrol <= $this->patrolsPerDay; $patrol++) {
            if ($patrol === $secondSitting) {
                $health = min($this->maxHealth, $health + $this->healing->naturalHealing(Sittings::GAP_MINUTES * 60, $this->maxHealth));
            }
            $health = $this->inTown($health, $carried, $stashed, $totals);

            $totals['patrols']++;
            $risk = $style->risk($patrol);
            $encounter = $this->patrolRules->encounter($risk, $this->catalog, $this->dice);
            $enemy = $encounter->enemy;
            if ($encounter->event !== null) {
                $totals['events']++;
                $choice = $this->patrolRules->choose($this->dice->one($encounter->event->choices), $this->dice);
                if ($choice->outcome->fight === null) {
                    $changes = $this->patrolRules->apply($choice->outcome, $risk, $health, $this->maxHealth, $carried);
                    $health += $changes->health;
                    $carried += $changes->supplies;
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
            $result = $this->fight($enemy, $this->combat->rules()->fighter($health, $this->maxHealth, $carried), $totals);
            $health = $result->player->health;
            $carried = $result->player->supplies;
            if ($result->fight->status !== FightStatus::Won) {
                $totals['lost']++;
                $totals['suppliesLost'] += $carried;
                $carried = 0;

                return;
            }

            $reward = $this->patrolRules->reward($result->fight->enemy, $risk);
            $totals['wins']++;
            $totals['xp'] += $reward->xp;
            $totals['earned'] += $reward->supplies;
            $carried += $reward->supplies;
        }

        $this->keepReserve($carried, $stashed);
    }

    /**
     * Back in town: heal under half health, then keep the bandage reserve on hand. Returns health.
     *
     * @param array<string, int> $totals Added to.
     */
    private function inTown(int $health, int &$carried, int &$stashed, array &$totals): int
    {
        if ($health * 2 < $this->maxHealth) {
            $heal = $this->healing->aidStationHeal($this->maxHealth - $health, $carried, $stashed);
            if ($heal->health > 0) {
                $health += $heal->health;
                $carried -= $heal->fromCarried;
                $stashed -= $heal->fromStash;
                $totals['heals']++;
                $totals['healCost'] += $heal->cost;
            }
        }

        $this->keepReserve($carried, $stashed);

        return $health;
    }

    /**
     * Stash what is carried above the bandage reserve, or take out what it is short, as far as
     * the stash goes.
     */
    private function keepReserve(int &$carried, int &$stashed): void
    {
        $toStash = $carried - $this->reserve();
        if ($toStash < 0) {
            $toStash = -min(-$toStash, $stashed);
        }

        $carried -= $toStash;
        $stashed += $toStash;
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
        $bandaged = false;

        while ($result->fight->isOpen()) {
            if ($result->fight->round >= self::ROUND_LIMIT) {
                throw new \LogicException(sprintf('A simulated fight ran past %d rounds. Check the fight numbers in the balance file.', self::ROUND_LIMIT));
            }

            $now = $result->player;
            $bandage = !$bandaged && $now->health < $low && $now->supplies >= $rules->bandageCost;
            $result = $this->combat->play($result->fight, $bandage ? Move::Bandage : Move::Attack, $now, 0);
            $bandaged = $bandage;
            $totals['bandages'] += $bandage ? 1 : 0;
            $totals['bandageCost'] += $bandage ? $now->supplies - $result->player->supplies : 0;
        }

        return $result;
    }
}
