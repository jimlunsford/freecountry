<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Balance\Balance;
use FreeCountry\Support\SettingsException;

/**
 * The healing numbers from config/balance.php: the aid station's price and natural healing.
 *
 * Natural healing brings health back at a steady rate: empty to full in healing.natural_minutes_to_full.
 * PlayerStates works it out from the time since health last changed, whenever the game looks.
 * The aid station heals to full, or as far as the player's supplies reach, at
 * healing.aid_station_supplies_per_health, carried supplies first, then stashed ones.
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

    /**
     * What one heal at the aid station does: to full, or as far as carried and stashed supplies
     * reach together. It pays from carried supplies first, then from the stash.
     *
     * @param int $missing Health missing.
     */
    public function aidStationHeal(int $missing, int $carried, int $stashed): Heal
    {
        $missing = max(0, $missing);
        $carried = max(0, $carried);
        $price = $this->aidStationSuppliesPerHealth;
        $affordable = $price === 0 ? $missing : intdiv($carried + max(0, $stashed), $price);
        $health = min($missing, $affordable);
        $cost = $this->aidStationPrice($health);
        $fromCarried = min($carried, $cost);

        return new Heal($health, $missing, $cost, $fromCarried, $cost - $fromCarried);
    }

    /**
     * Seconds natural healing takes from empty to full.
     */
    public function naturalSecondsToFull(): int
    {
        return $this->naturalMinutesToFull * 60;
    }

    /**
     * Whole points of health natural healing brings back in this many seconds, for a player whose
     * full health is $maxHealth. Not capped at full: the caller caps it.
     */
    public function naturalHealing(int $seconds, int $maxHealth): int
    {
        if ($seconds <= 0 || $maxHealth <= 0) {
            return 0;
        }

        return intdiv($seconds * $maxHealth, $this->naturalSecondsToFull());
    }

    /**
     * The fewest seconds in which natural healing brings back this much health. Moving the
     * healing clock on by this much keeps the part of a point still on its way.
     */
    public function naturalSeconds(int $health, int $maxHealth): int
    {
        if ($health <= 0 || $maxHealth <= 0) {
            return 0;
        }

        return intdiv($health * $this->naturalSecondsToFull() + $maxHealth - 1, $maxHealth);
    }
}
