<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Support\SettingsException;

/**
 * The gear numbers in config/balance.php's gear section: the tiers, what a drop adds, how often a
 * win drops gear, the pack, the kit grades and the boss gear.
 *
 * Dutch's weapon and armor come in five tiers, a new one every 2 levels from level 1. A tier's
 * weapon adds its attack, and its armor its defense: the gear budget. A drop adds drop_bonus more.
 * Each kind of kit has two or three grades, each with the level it needs and what it adds to its
 * move. Armory gives each item in config/gear.php its numbers from here.
 *
 * Every number is checked when the rules load, so a typo stops the game loudly.
 */
final class GearRules
{
    /**
     * @param list<array{level: int, attack: int, defense: int}> $tiers Tier 1 first. Each tier comes
     *     in at its level, and adds its weapon's Attack and its armor's Defense.
     * @param array<string, list<array{level: int, bonus: int}>> $kit Each kind's grades, grade 1
     *     first, keyed by kind.
     * @param array<string, int> $dropOneIn One win in this many drops gear, keyed by risk. 0 is never.
     * @param int $maxLevel The highest level a player can reach. Every gear level is at or under it.
     * @param array<string, array{level: int, attack: int, defense: int}> $boss The boss gear's
     *     numbers, by item id (decision 51): the level it needs and what it adds.
     */
    public function __construct(
        private readonly array $tiers,
        public readonly int $dropBonus,
        public readonly int $packSize,
        private readonly array $kit,
        private readonly array $dropOneIn,
        public readonly int $maxLevel,
        private readonly array $boss = [],
    ) {
        $problems = [];
        foreach ($boss as $id => $numbers) {
            $at = 'gear.boss.' . $id;
            self::check($problems, $at . '.level', $numbers['level'], 1, $maxLevel);
            self::check($problems, $at . '.attack', $numbers['attack'], 0, 1000);
            self::check($problems, $at . '.defense', $numbers['defense'], 0, 1000);
        }
        if ($tiers === []) {
            $problems[] = 'gear.tiers needs at least one tier.';
        }
        $before = null;
        foreach ($tiers as $index => $tier) {
            $at = 'gear.tiers.' . ($index + 1);
            if ($before === null && $tier['level'] !== 1) {
                $problems[] = $at . '.level must be 1: every player starts with tier 1.';
            }
            if ($before !== null && $tier['level'] <= $before['level']) {
                $problems[] = $at . '.level must be above the tier before.';
            }
            if ($tier['level'] > $maxLevel) {
                $problems[] = sprintf('%s.level is %d. It must be at most player.max_level, %d.', $at, $tier['level'], $maxLevel);
            }
            foreach (['attack', 'defense'] as $stat) {
                if ($tier[$stat] < 0 || $tier[$stat] > 1000) {
                    $problems[] = sprintf('%s.%s is %d. It must be 0 to 1000.', $at, $stat, $tier[$stat]);
                } elseif ($before !== null && $tier[$stat] < $before[$stat]) {
                    $problems[] = sprintf('%s.%s must not be below the tier before.', $at, $stat);
                }
            }
            $before = $tier;
        }

        self::check($problems, 'gear.drop_bonus', $dropBonus, 0, 1000);
        self::check($problems, 'gear.pack_size', $packSize, 1, 100);

        foreach (Risk::cases() as $risk) {
            $oneIn = $dropOneIn[$risk->value] ?? null;
            if ($oneIn === null) {
                $problems[] = sprintf('gear.drop_one_in.%s is missing.', $risk->value);
            } else {
                self::check($problems, 'gear.drop_one_in.' . $risk->value, $oneIn, 0, 1000000);
            }
        }

        foreach (KitKind::cases() as $kind) {
            $grades = $kit[$kind->value] ?? [];
            if ($grades === []) {
                $problems[] = sprintf('gear.kit.%s needs at least one grade.', $kind->value);
            }
            $before = null;
            foreach ($grades as $index => $grade) {
                $at = sprintf('gear.kit.%s.%d', $kind->value, $index + 1);
                self::check($problems, $at . '.level', $grade['level'], $before === null ? 1 : $before['level'] + 1, $maxLevel);
                self::check($problems, $at . '.' . $kind->key(), $grade['bonus'], $before === null ? 1 : $before['bonus'], $kind->maxBonus());
                $before = $grade;
            }
        }

        if ($problems !== []) {
            throw new SettingsException("The gear numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance): self
    {
        $tiers = [];
        foreach (self::numbered($balance, 'gear.tiers') as $number) {
            $at = 'gear.tiers.' . $number . '.';
            $tiers[] = [
                'level' => $balance->int($at . 'level'),
                'attack' => $balance->int($at . 'attack'),
                'defense' => $balance->int($at . 'defense'),
            ];
        }

        $kit = [];
        foreach (KitKind::cases() as $kind) {
            $grades = [];
            foreach (self::numbered($balance, 'gear.kit.' . $kind->value) as $number) {
                $at = 'gear.kit.' . $kind->value . '.' . $number . '.';
                $grades[] = ['level' => $balance->int($at . 'level'), 'bonus' => $balance->int($at . $kind->key())];
            }
            $kit[$kind->value] = $grades;
        }

        $dropOneIn = [];
        foreach (Risk::cases() as $risk) {
            $dropOneIn[$risk->value] = $balance->int('gear.drop_one_in.' . $risk->value);
        }

        $boss = [];
        foreach (array_keys($balance->array('gear.boss')) as $id) {
            $at = 'gear.boss.' . $id . '.';
            $boss[(string) $id] = [
                'level' => $balance->int($at . 'level'),
                'attack' => $balance->has($at . 'attack') ? $balance->int($at . 'attack') : 0,
                'defense' => $balance->has($at . 'defense') ? $balance->int($at . 'defense') : 0,
            ];
        }

        return new self(
            $tiers,
            $balance->int('gear.drop_bonus'),
            $balance->int('gear.pack_size'),
            $kit,
            $dropOneIn,
            $balance->int('player.max_level'),
            $boss,
        );
    }

    /**
     * The boss gear's numbers, by item id: the level it needs and what it adds.
     *
     * @return array<string, array{level: int, attack: int, defense: int}>
     */
    public function boss(): array
    {
        return $this->boss;
    }

    /**
     * How many tiers there are.
     */
    public function tiers(): int
    {
        return count($this->tiers);
    }

    /**
     * Dutch's tier for a level: the highest tier that has come in by then. Drops come at it too.
     */
    public function tier(int $level): int
    {
        $tier = 1;
        foreach ($this->tiers as $index => $numbers) {
            if ($level >= $numbers['level']) {
                $tier = $index + 1;
            }
        }

        return $tier;
    }

    /**
     * The level a tier comes in at, and the level its items need.
     */
    public function tierLevel(int $tier): int
    {
        return $this->numbers($tier)['level'];
    }

    /**
     * What the tier's weapon adds to Attack.
     */
    public function tierAttack(int $tier): int
    {
        return $this->numbers($tier)['attack'];
    }

    /**
     * What the tier's armor adds to Defense.
     */
    public function tierDefense(int $tier): int
    {
        return $this->numbers($tier)['defense'];
    }

    /**
     * How many grades a kind of kit has.
     */
    public function grades(KitKind $kind): int
    {
        return count($this->kit[$kind->value] ?? []);
    }

    /**
     * The level a kit grade needs.
     */
    public function gradeLevel(KitKind $kind, int $grade): int
    {
        return $this->grade($kind, $grade)['level'];
    }

    /**
     * What a kit grade adds to its move.
     */
    public function gradeBonus(KitKind $kind, int $grade): int
    {
        return $this->grade($kind, $grade)['bonus'];
    }

    /**
     * One win in this many drops gear at the risk. 0 is never.
     */
    public function dropOneIn(Risk $risk): int
    {
        return $this->dropOneIn[$risk->value] ?? 0;
    }

    /**
     * The chance a win at the risk drops gear, from 0 to 1. The simulators count drops with it.
     */
    public function dropChance(Risk $risk): float
    {
        $oneIn = $this->dropOneIn($risk);

        return $oneIn > 0 ? 1 / $oneIn : 0.0;
    }

    /**
     * @return array{level: int, attack: int, defense: int}
     */
    private function numbers(int $tier): array
    {
        return $this->tiers[$tier - 1] ?? throw new \InvalidArgumentException(sprintf('Tier must be 1 to %d.', count($this->tiers)));
    }

    /**
     * @return array{level: int, bonus: int}
     */
    private function grade(KitKind $kind, int $grade): array
    {
        return $this->kit[$kind->value][$grade - 1]
            ?? throw new \InvalidArgumentException(sprintf('%s grade must be 1 to %d.', $kind->label(), $this->grades($kind)));
    }

    /**
     * The keys of a list numbered from 1, in order: gear.tiers and each kind's grades.
     *
     * @return list<int>
     */
    private static function numbered(Balance $balance, string $key): array
    {
        $count = count($balance->array($key));
        if ($count === 0 || array_keys($balance->array($key)) !== range(1, $count)) {
            throw new SettingsException(sprintf('%s must list its entries from 1, in order.', $key));
        }

        return range(1, $count);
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
