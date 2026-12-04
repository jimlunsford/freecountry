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
 * The day simulator. A careful player plays a whole day's patrols in one sitting, with no natural
 * healing, which is the worst case. The day ends early at a lost fight.
 *
 * Each day starts at full health, carrying the starting supplies. Careful means:
 *
 * - Before each patrol, with health under half, they heal to full at the aid station's price,
 *   when the supplies they carry cover it.
 * - In a fight they Attack, and Bandage instead when health is under the low-health line and
 *   they carry a bandage's cost. Never twice in a row: a bandage heals less than most hits, so
 *   bandaging every round only spends supplies and puts off the end.
 * - They never fall back.
 * - At an event they take any choice, each as likely as the next.
 *
 * It runs the game's own rules: the same encounter, event and fight code the patrol screen uses.
 */
final class DaySimulator
{
    /**
     * No fight lasts this long. It only stops a loop if the balance file ever breaks that.
     */
    private const ROUND_LIMIT = 1000;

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
     * Play $days days in this style.
     */
    public function run(PlayStyle $style, int $days): DayResults
    {
        if ($days < 1) {
            throw new \InvalidArgumentException('Play at least one day.');
        }

        $totals = ['lost' => 0, 'patrols' => 0, 'fights' => 0, 'wins' => 0, 'events' => 0, 'xp' => 0, 'earned' => 0, 'heals' => 0, 'healCost' => 0, 'bandages' => 0];
        for ($day = 0; $day < $days; $day++) {
            $this->day($style, $totals);
        }

        return new DayResults(
            $style,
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
        );
    }

    /**
     * @param array<string, int> $totals Added to.
     */
    private function day(PlayStyle $style, array &$totals): void
    {
        $health = $this->maxHealth;
        $supplies = $this->startingSupplies;

        for ($patrol = 1; $patrol <= $this->patrolsPerDay; $patrol++) {
            if ($health * 2 < $this->maxHealth) {
                $price = $this->healing->aidStationPrice($this->maxHealth - $health);
                if ($price <= $supplies) {
                    $supplies -= $price;
                    $health = $this->maxHealth;
                    $totals['heals']++;
                    $totals['healCost'] += $price;
                }
            }

            $totals['patrols']++;
            $risk = $style->risk($patrol);
            $encounter = $this->patrolRules->encounter($risk, $this->catalog, $this->dice);
            $enemy = $encounter->enemy;
            if ($encounter->event !== null) {
                $totals['events']++;
                $choice = $this->patrolRules->choose($this->dice->one($encounter->event->choices), $this->dice);
                if ($choice->outcome->fight === null) {
                    $changes = $this->patrolRules->apply($choice->outcome, $risk, $health, $this->maxHealth, $supplies);
                    $health += $changes->health;
                    $supplies += $changes->supplies;
                    $totals['earned'] += max(0, $changes->supplies);
                    continue;
                }
                $enemy = $this->catalog->enemy($choice->outcome->fight);
            }
            if ($enemy === null) {
                throw new \LogicException('A patrol ran into neither an event nor an enemy.');
            }

            $totals['fights']++;
            $result = $this->fight($enemy, $this->combat->rules()->fighter($health, $this->maxHealth, $supplies), $totals);
            $health = $result->player->health;
            $supplies = $result->player->supplies;
            if ($result->fight->status !== FightStatus::Won) {
                $totals['lost']++;

                return;
            }

            $reward = $this->patrolRules->reward($result->fight->enemy, $risk);
            $totals['wins']++;
            $totals['xp'] += $reward->xp;
            $totals['earned'] += $reward->supplies;
            $supplies += $reward->supplies;
        }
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
        }

        return $result;
    }
}
