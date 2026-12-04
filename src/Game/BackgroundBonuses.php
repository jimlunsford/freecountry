<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Support\SettingsException;

/**
 * Each background's small bonus, from config/balance.php. A background without a bonus in a
 * method gets 0 there. Null stands for no background, as in the simulators' plain careful player.
 */
final class BackgroundBonuses
{
    public function __construct(
        public readonly int $mechanicTradePercent,
        public readonly int $nurseHealPercent,
        public readonly int $hunterSuppliesPercent,
        public readonly int $copFirstMovePercent,
        public readonly int $veteranDamagePercent,
        public readonly int $farmerHealthPercent,
        public readonly int $firefighterDamageTakenPercent,
    ) {
        $problems = [];
        foreach ([
            'backgrounds.mechanic.trade_percent' => [$mechanicTradePercent, 99],
            'backgrounds.nurse.heal_percent' => [$nurseHealPercent, 1000],
            'backgrounds.hunter.supplies_percent' => [$hunterSuppliesPercent, 1000],
            'backgrounds.cop.first_move_percent' => [$copFirstMovePercent, 100],
            'backgrounds.veteran.damage_percent' => [$veteranDamagePercent, 1000],
            'backgrounds.farmer.health_percent' => [$farmerHealthPercent, 1000],
            'backgrounds.firefighter.damage_taken_percent' => [$firefighterDamageTakenPercent, 99],
        ] as $key => [$value, $max]) {
            if ($value < 0 || $value > $max) {
                $problems[] = sprintf('%s is %d. It must be 0 to %d.', $key, $value, $max);
            }
        }

        if ($problems !== []) {
            throw new SettingsException("The background numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance): self
    {
        return new self(
            $balance->int('backgrounds.mechanic.trade_percent'),
            $balance->int('backgrounds.nurse.heal_percent'),
            $balance->int('backgrounds.hunter.supplies_percent'),
            $balance->int('backgrounds.cop.first_move_percent'),
            $balance->int('backgrounds.veteran.damage_percent'),
            $balance->int('backgrounds.farmer.health_percent'),
            $balance->int('backgrounds.firefighter.damage_taken_percent'),
        );
    }

    /**
     * Mechanic: how much better their trades with Dutch are, in percent. Phase 3, prompt 3 uses it.
     */
    public function tradePercent(?Background $background): int
    {
        return $background === Background::Mechanic ? $this->mechanicTradePercent : 0;
    }

    /**
     * Nurse: how much more the aid station heals for the same supplies, in percent.
     */
    public function healPercent(?Background $background): int
    {
        return $background === Background::Nurse ? $this->nurseHealPercent : 0;
    }

    /**
     * Hunter: how many more supplies a win pays, in percent.
     */
    public function suppliesPercent(?Background $background): int
    {
        return $background === Background::Hunter ? $this->hunterSuppliesPercent : 0;
    }

    /**
     * Cop: in how many fights, in percent, they move first. The enemy doesn't act in round one.
     */
    public function firstMovePercent(?Background $background): int
    {
        return $background === Background::Cop ? $this->copFirstMovePercent : 0;
    }

    /**
     * Veteran: how much more damage a hit does, in percent.
     */
    public function damagePercent(?Background $background): int
    {
        return $background === Background::Veteran ? $this->veteranDamagePercent : 0;
    }

    /**
     * Farmer: how much more full health, in percent.
     */
    public function healthPercent(?Background $background): int
    {
        return $background === Background::Farmer ? $this->farmerHealthPercent : 0;
    }

    /**
     * Firefighter: how much less damage a hit on them does, in percent.
     */
    public function damageTakenPercent(?Background $background): int
    {
        return $background === Background::Firefighter ? $this->firefighterDamageTakenPercent : 0;
    }

    /**
     * Supplies from a win, with the hunter's bonus, rounded to the nearest whole number, halves up.
     */
    public function winSupplies(int $supplies, ?Background $background): int
    {
        return self::plusPercent($supplies, $this->suppliesPercent($background));
    }

    /**
     * An amount plus a percent of it, rounded to the nearest whole number, halves up.
     */
    public static function plusPercent(int $amount, int $percent): int
    {
        return intdiv(2 * $amount * (100 + $percent) + 100, 200);
    }
}
