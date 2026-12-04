<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Game\Gear\GearStandIn;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Support\SettingsException;

/**
 * How strong a player is: their base numbers, what their levels add, what they wear and their
 * background's bonuses, all from config/balance.php.
 *
 * Full health: player.max_health, plus levels.health for each level above 1, plus the farmer's
 * share. Attack and Defense: player.attack and player.defense, plus what the levels add, plus the
 * weapon's Attack and the armor's Defense. Until Phase 3, prompt 2, what a player wears is the gear
 * stand-in: Dutch's tier for their level.
 */
final class PlayerRules
{
    public function __construct(
        public readonly int $baseHealth,
        public readonly int $baseAttack,
        public readonly int $baseDefense,
        private readonly Levels $levels,
        private readonly GearStandIn $gear,
        private readonly BackgroundBonuses $bonuses,
    ) {
        $problems = [];
        foreach (['player.max_health' => [$baseHealth, 1], 'player.attack' => [$baseAttack, 1], 'player.defense' => [$baseDefense, 0]] as $key => [$value, $min]) {
            if ($value < $min || $value > 10000) {
                $problems[] = sprintf('%s is %d. It must be %d to 10000.', $key, $value, $min);
            }
        }

        if ($problems !== []) {
            throw new SettingsException("The player numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance): self
    {
        return new self(
            $balance->int('player.max_health'),
            $balance->int('player.attack'),
            $balance->int('player.defense'),
            Levels::fromBalance($balance),
            GearStandIn::fromBalance($balance),
            BackgroundBonuses::fromBalance($balance),
        );
    }

    public function levels(): Levels
    {
        return $this->levels;
    }

    public function gear(): GearStandIn
    {
        return $this->gear;
    }

    public function bonuses(): BackgroundBonuses
    {
        return $this->bonuses;
    }

    /**
     * A player's numbers at a level, with their background (null for none), wearing $loadout, or
     * the gear stand-in for the level when it is null.
     */
    public function stats(int $level, ?Background $background, ?Loadout $loadout = null): PlayerStats
    {
        $level = max(1, min($level, $this->levels->maxLevel));
        $growth = $this->levels->growth($level);
        $loadout ??= $this->gear->loadout($level);

        return new PlayerStats(
            $level,
            $this->maxHealth($level, $background),
            $this->baseAttack + $growth->attack + $loadout->attack,
            $this->baseDefense + $growth->defense + $loadout->defense,
            $this->bonuses->damagePercent($background),
            $this->bonuses->damageTakenPercent($background),
            $this->bonuses->firstMovePercent($background),
            $background,
            $loadout,
            $this->levels->mark($level),
            $level < $this->levels->maxLevel ? $this->levels->mark($level + 1) : null,
        );
    }

    /**
     * Full health at a level, with the farmer's share.
     */
    public function maxHealth(int $level, ?Background $background): int
    {
        $health = $this->baseHealth + $this->levels->growth($level)->health;

        return BackgroundBonuses::plusPercent($health, $this->bonuses->healthPercent($background));
    }

    /**
     * What a player gains going up from one level to another: full health, the background's share
     * included, and the Attack and Defense the levels add. Gear is not part of it.
     */
    public function gained(int $from, int $to, ?Background $background): Growth
    {
        $levels = $this->levels->growth($to)->minus($this->levels->growth($from));

        return new Growth($this->maxHealth($to, $background) - $this->maxHealth($from, $background), $levels->attack, $levels->defense);
    }
}
