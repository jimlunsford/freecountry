<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Balance\Balance;
use FreeCountry\Support\SettingsException;

/**
 * The healing numbers from config/balance.php: the aid station's price and natural healing.
 *
 * Prompt 3 builds the aid station screen and natural healing. The day simulator already pays the
 * aid station's price, so the targets hold with the price the game will charge.
 */
final class HealingRules
{
    public function __construct(
        public readonly int $aidStationSuppliesPerHealth,
        public readonly int $naturalMinutesToFull,
    ) {
        $problems = [];
        if ($aidStationSuppliesPerHealth < 0 || $aidStationSuppliesPerHealth > 1000) {
            $problems[] = sprintf('healing.aid_station_supplies_per_health is %d. It must be 0 to 1000.', $aidStationSuppliesPerHealth);
        }
        if ($naturalMinutesToFull < 1 || $naturalMinutesToFull > 10080) {
            $problems[] = sprintf('healing.natural_minutes_to_full is %d. It must be 1 to 10080 (a week).', $naturalMinutesToFull);
        }

        if ($problems !== []) {
            throw new SettingsException("The healing numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance): self
    {
        return new self(
            $balance->int('healing.aid_station_supplies_per_health'),
            $balance->int('healing.natural_minutes_to_full'),
        );
    }

    /**
     * What the aid station charges, in supplies, to heal this much health.
     */
    public function aidStationPrice(int $health): int
    {
        return max(0, $health) * $this->aidStationSuppliesPerHealth;
    }
}
