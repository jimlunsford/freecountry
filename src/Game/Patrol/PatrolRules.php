<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Choice;
use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Dice;
use FreeCountry\Game\Enemy;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Outcome;
use FreeCountry\Game\Role;
use FreeCountry\Game\Size;
use FreeCountry\Game\Story\StoryChance;
use FreeCountry\Support\SettingsException;

/**
 * The patrol numbers from config/balance.php: each risk's event chance, pay, XP and enemy roles,
 * the factions, and what an event's sizes are worth. And the rules built on them: what a patrol
 * runs into, how an event choice ends, and what each result pays or costs.
 */
final class PatrolRules
{
    /**
     * @param array<string, array{event: int, pay: int, xp: int, roles: array<string, int>}> $risks Keyed by risk.
     * @param array<string, int> $factions Faction weights, keyed by faction.
     * @param array<string, int> $eventSupplies Supplies by size.
     * @param array<string, int> $eventHealthPercent Health by size, in percent of full health.
     */
    public function __construct(
        private readonly array $risks,
        private readonly array $factions,
        private readonly int $sometimesPercent,
        private readonly array $eventSupplies,
        private readonly array $eventHealthPercent,
    ) {
        $problems = [];
        foreach (Risk::cases() as $risk) {
            $numbers = $risks[$risk->value] ?? null;
            $at = 'patrol.risks.' . $risk->value;
            if ($numbers === null) {
                $problems[] = $at . ' is missing.';
                continue;
            }
            self::check($problems, $at . '.event_percent', $numbers['event'], 0, 100);
            self::check($problems, $at . '.pay_percent', $numbers['pay'], 0, 1000);
            self::check($problems, $at . '.xp_percent', $numbers['xp'], 0, 1000);
            self::checkWeights($problems, $at . '.roles', $numbers['roles'], array_map(static fn (Role $role): string => $role->value, Role::cases()));
        }
        self::checkWeights($problems, 'patrol.factions', $factions, array_map(static fn (Faction $faction): string => $faction->value, Faction::cases()));
        self::check($problems, 'events.sometimes_percent', $sometimesPercent, 0, 100);
        foreach (Size::cases() as $size) {
            self::check($problems, 'events.supplies.' . $size->value, $eventSupplies[$size->value] ?? -1, 0, 100000);
            self::check($problems, 'events.health_percent.' . $size->value, $eventHealthPercent[$size->value] ?? -1, 0, 100);
        }

        if ($problems !== []) {
            throw new SettingsException("The patrol numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance): self
    {
        $risks = [];
        foreach (Risk::cases() as $risk) {
            $at = 'patrol.risks.' . $risk->value;
            $risks[$risk->value] = [
                'event' => $balance->int($at . '.event_percent'),
                'pay' => $balance->int($at . '.pay_percent'),
                'xp' => $balance->int($at . '.xp_percent'),
                'roles' => self::weights($balance->array($at . '.roles'), $at . '.roles'),
            ];
        }

        $supplies = [];
        $health = [];
        foreach (Size::cases() as $size) {
            $supplies[$size->value] = $balance->int('events.supplies.' . $size->value);
            $health[$size->value] = $balance->int('events.health_percent.' . $size->value);
        }

        return new self(
            $risks,
            self::weights($balance->array('patrol.factions'), 'patrol.factions'),
            $balance->int('events.sometimes_percent'),
            $supplies,
            $health,
        );
    }

    /**
     * The chance, in percent, that a patrol at this risk is an event.
     */
    public function eventPercent(Risk $risk): int
    {
        return $this->risk($risk)['event'];
    }

    /**
     * The chance, in percent, that a patrol at this risk is an event for a player whose radio adds
     * $radioPercent. Never more than 100.
     */
    public function eventChance(Risk $risk, int $radioPercent = 0): int
    {
        return min(100, $this->eventPercent($risk) + max(0, $radioPercent));
    }

    /**
     * What this risk pays in supplies, in percent of a Patrol's pay.
     */
    public function payPercent(Risk $risk): int
    {
        return $this->risk($risk)['pay'];
    }

    /**
     * What this risk pays in XP, in percent of a Patrol's.
     */
    public function xpPercent(Risk $risk): int
    {
        return $this->risk($risk)['xp'];
    }

    /**
     * How often each role shows up at this risk, by weight.
     *
     * @return array<string, int>
     */
    public function roleWeights(Risk $risk): array
    {
        return $this->risk($risk)['roles'];
    }

    /**
     * @return array<string, int>
     */
    public function factionWeights(): array
    {
        return $this->factions;
    }

    /**
     * Supplies at this risk's pay, rounded to the nearest whole number, halves up.
     */
    public function pay(Risk $risk, int $amount): int
    {
        return self::percentOf($amount, $this->payPercent($risk));
    }

    /**
     * XP at this risk's XP pay, rounded to the nearest whole number, halves up.
     */
    public function xp(Risk $risk, int $amount): int
    {
        return self::percentOf($amount, $this->xpPercent($risk));
    }

    /**
     * What a win against an enemy pays at this risk.
     *
     * @param int $suppliesPercent How many more supplies the win pays, in percent: the hunter's bonus.
     */
    public function reward(EnemyStats $enemy, Risk $risk, int $suppliesPercent = 0): Changes
    {
        $supplies = $this->pay($risk, $enemy->supplies);

        return new Changes($this->xp($risk, $enemy->xp), self::percentOf($supplies, 100 + $suppliesPercent));
    }

    /**
     * What a patrol runs into. First the event chance, with what a radio adds; otherwise an enemy,
     * by the risk's role weights and the faction weights. Every event, and every enemy that fits,
     * is as likely as the next.
     *
     * While the story has events open, an event is a story event at the story's share, in place of
     * a normal one (decision 54): a story event never adds an event. Then the open events are each
     * as likely as the next. While a step waits for the open set, every patrol is a story event
     * until the set is found (decision 59), and so is the patrol the dev tools made one: no roll for
     * the event chance or the share.
     *
     * @param int $radioPercent What the player's radio adds to the event chance, in percent.
     */
    public function encounter(Risk $risk, Catalog $catalog, Dice $dice, int $radioPercent = 0, ?StoryChance $story = null): Encounter
    {
        $storyEvents = $story->events ?? [];
        if ($story !== null && $storyEvents !== [] && $story->certain()) {
            return Encounter::event($dice->one($storyEvents), true);
        }
        if ($dice->percent($this->eventChance($risk, $radioPercent))) {
            if ($story !== null && $storyEvents !== [] && $dice->percent($story->share)) {
                return Encounter::event($dice->one($storyEvents), true);
            }

            return Encounter::event($dice->one(array_values($catalog->events())));
        }

        $role = Role::from($dice->pick($this->roleWeights($risk)));
        $faction = Faction::from($dice->pick($this->factions));

        return Encounter::fight($dice->one(self::pool($role, $faction, $catalog)));
    }

    /**
     * How likely each enemy is when a patrol at this risk is a fight, as fractions that add up to
     * 1. The same weights encounter() rolls with. The fight simulator weighs each enemy by them.
     *
     * @return array<string, float> Keyed by enemy id. Enemies the risk never meets are left out.
     */
    public function enemyChances(Risk $risk, Catalog $catalog): array
    {
        $roles = $this->roleWeights($risk);
        $roleTotal = array_sum($roles);
        $factionTotal = array_sum($this->factions);

        $chances = [];
        foreach ($roles as $role => $roleWeight) {
            foreach ($this->factions as $faction => $factionWeight) {
                if ($roleWeight === 0 || $factionWeight === 0) {
                    continue;
                }
                $pool = self::pool(Role::from($role), Faction::from($faction), $catalog);
                foreach ($pool as $enemy) {
                    $chances[$enemy->id] = ($chances[$enemy->id] ?? 0.0) + $roleWeight / $roleTotal * $factionWeight / $factionTotal / count($pool);
                }
            }
        }

        return $chances;
    }

    /**
     * How an event choice ends: its usual result, or its "sometimes" result at
     * events.sometimes_percent.
     */
    public function choose(Choice $choice, Dice $dice): ChoiceResult
    {
        if ($choice->sometimes !== null && $dice->percent($this->sometimesPercent)) {
            return new ChoiceResult($choice->sometimes, true);
        }

        return new ChoiceResult($choice->usually, false);
    }

    /**
     * What an event result without a fight does to the player. Supplies found are paid at the
     * risk's pay. Lost supplies come out of carried supplies and never go below 0. Health lost
     * never drops the player below 1.
     */
    public function apply(Outcome $outcome, Risk $risk, int $health, int $maxHealth, int $supplies): Changes
    {
        $suppliesAfter = $supplies;
        $healthAfter = $health;

        if ($outcome->gainSupplies !== null) {
            $suppliesAfter += $this->pay($risk, $this->eventSupplies[$outcome->gainSupplies->value] ?? 0);
        }
        if ($outcome->loseSupplies !== null) {
            $suppliesAfter -= min($suppliesAfter, $this->eventSupplies[$outcome->loseSupplies->value] ?? 0);
        }
        if ($outcome->gainHealth !== null) {
            $healthAfter = min($maxHealth, $healthAfter + $this->health($outcome->gainHealth, $maxHealth));
        }
        if ($outcome->loseHealth !== null) {
            $healthAfter -= min(max(0, $healthAfter - 1), $this->health($outcome->loseHealth, $maxHealth));
        }

        return new Changes(0, $suppliesAfter - $supplies, $healthAfter - $health);
    }

    /**
     * An event size's health, in points.
     */
    private function health(Size $size, int $maxHealth): int
    {
        return intdiv(2 * $maxHealth * ($this->eventHealthPercent[$size->value] ?? 0) + 100, 200);
    }

    /**
     * The enemies a fight can bring for a role and faction: those of both, or, if the faction has
     * none of that role, every enemy of the role.
     *
     * @return non-empty-list<Enemy>
     */
    private static function pool(Role $role, Faction $faction, Catalog $catalog): array
    {
        $ofRole = array_values(array_filter($catalog->enemies(), static fn (Enemy $enemy): bool => $enemy->role === $role));
        $fits = array_values(array_filter($ofRole, static fn (Enemy $enemy): bool => $enemy->faction === $faction));
        $pool = $fits !== [] ? $fits : $ofRole;
        if ($pool === []) {
            throw new \LogicException(sprintf('No enemy in config/enemies.php has the role %s.', $role->value));
        }

        return $pool;
    }

    /**
     * An amount times a percent, rounded to the nearest whole number, halves up.
     */
    private static function percentOf(int $amount, int $percent): int
    {
        return intdiv(2 * $amount * $percent + 100, 200);
    }

    /**
     * @return array{event: int, pay: int, xp: int, roles: array<string, int>}
     */
    private function risk(Risk $risk): array
    {
        return $this->risks[$risk->value] ?? throw new \LogicException(sprintf('No numbers for risk %s.', $risk->value));
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, int>
     */
    private static function weights(array $data, string $at): array
    {
        $weights = [];
        foreach ($data as $key => $weight) {
            if (!is_int($weight)) {
                throw new SettingsException(sprintf('%s.%s must be a whole number.', $at, $key));
            }
            $weights[(string) $key] = $weight;
        }

        return $weights;
    }

    /**
     * @param list<string> $problems
     * @param array<string, int> $weights
     * @param list<string> $keys
     */
    private static function checkWeights(array &$problems, string $at, array $weights, array $keys): void
    {
        $have = array_keys($weights);
        sort($have);
        sort($keys);
        if ($have !== $keys) {
            $problems[] = sprintf('%s must give a weight to each of: %s.', $at, implode(', ', $keys));

            return;
        }
        foreach ($weights as $key => $weight) {
            self::check($problems, $at . '.' . $key, $weight, 0, 1000000);
        }
        if (array_sum($weights) === 0) {
            $problems[] = sprintf('%s: at least one weight must be above 0.', $at);
        }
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
