<?php

declare(strict_types=1);

namespace FreeCountry\Game\Shop;

use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\Slot;

/**
 * Dutch's captured piece for a game day (decision 45): one faction's weapon or armor, drop quality.
 *
 * The side and the slot come from the game day itself, so every player sees the same ones that
 * day, and the next day at 0400 brings new ones. Each player sees the piece at their own tier. No
 * die is rolled: the day's SHA-256 picks the side, every side as likely as the others, and the
 * slot, weapon or armor at even odds. A reload, a second tab or another player always finds the
 * same piece.
 */
final class CapturedPiece
{
    /**
     * The side and the slot for a game day, like "2026-12-05".
     *
     * @return array{Faction, Slot}
     */
    public static function pick(string $gameDay): array
    {
        $hash = hash('sha256', 'captured:' . $gameDay, true);
        $factions = Faction::cases();
        $number = unpack('N', substr($hash, 0, 4));
        $side = is_array($number) && is_int($number[1] ?? null) ? $number[1] : 0;

        return [
            $factions[$side % count($factions)],
            ord($hash[4]) % 2 === 0 ? Slot::Weapon : Slot::Armor,
        ];
    }

    /**
     * The captured piece for a game day, at a tier.
     */
    public static function item(Armory $armory, string $gameDay, int $tier): GearItem
    {
        [$faction, $slot] = self::pick($gameDay);

        return $armory->drop($faction, $slot, $tier);
    }
}
