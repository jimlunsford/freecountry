<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

use FreeCountry\Balance\Balance;
use FreeCountry\Support\SettingsException;

/**
 * The gear stand-in, and the gear budget in config/balance.php (gear.tiers).
 *
 * Until Phase 3, prompt 2 builds real gear, every player fights as if wearing Dutch's weapon and
 * armor for their level: tier 1 from level 1, then a new tier every 2 levels. loadout() is the one
 * place that decides what a player wears. Prompt 2 swaps it for the gear the player actually has
 * on. The simulators use the same budget.
 */
final class GearStandIn
{
    /**
     * @param list<array{level: int, attack: int, defense: int}> $tiers Tier 1 first. Each tier comes
     *     in at its level, and adds its weapon's Attack and its armor's Defense.
     */
    public function __construct(private readonly array $tiers)
    {
        $problems = [];
        if ($tiers === []) {
            $problems[] = 'gear.tiers needs at least one tier.';
        }
        $before = null;
        foreach ($tiers as $index => $tier) {
            $at = 'gear.tiers.' . ($index + 1);
            if ($before === null && $tier['level'] !== 1) {
                $problems[] = $at . '.level must be 1: every player wears tier 1 from the start.';
            }
            if ($before !== null && $tier['level'] <= $before['level']) {
                $problems[] = $at . '.level must be above the tier before.';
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

        if ($problems !== []) {
            throw new SettingsException("The gear numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance): self
    {
        $tiers = [];
        $number = 1;
        foreach ($balance->array('gear.tiers') as $key => $tier) {
            if ($key !== $number || !is_array($tier)) {
                throw new SettingsException('gear.tiers must list the tiers from 1, in order.');
            }
            $at = 'gear.tiers.' . $number . '.';
            $tiers[] = [
                'level' => $balance->int($at . 'level'),
                'attack' => $balance->int($at . 'attack'),
                'defense' => $balance->int($at . 'defense'),
            ];
            $number++;
        }

        return new self($tiers);
    }

    /**
     * How many tiers there are.
     */
    public function tiers(): int
    {
        return count($this->tiers);
    }

    /**
     * Dutch's tier for a level: the highest tier that has come in by then.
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
     * The level a tier comes in at.
     */
    public function level(int $tier): int
    {
        return $this->numbers($tier)['level'];
    }

    /**
     * What a player wears at this level: the stand-in, Dutch's tier for the level.
     */
    public function loadout(int $level): Loadout
    {
        return $this->tierLoadout($this->tier($level));
    }

    /**
     * A tier's weapon and armor. Tier 0 is no gear.
     */
    public function tierLoadout(int $tier): Loadout
    {
        if ($tier === 0) {
            return Loadout::none();
        }
        $numbers = $this->numbers($tier);

        return new Loadout($tier, $numbers['attack'], $numbers['defense']);
    }

    /**
     * @return array{level: int, attack: int, defense: int}
     */
    private function numbers(int $tier): array
    {
        return $this->tiers[$tier - 1] ?? throw new \InvalidArgumentException(sprintf('Tier must be 1 to %d.', count($this->tiers)));
    }
}
