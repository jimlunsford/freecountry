<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

use FreeCountry\Game\Faction;

/**
 * One gear item with its numbers: its slot, the level a player needs to wear it, and what it
 * adds. A weapon adds Attack, armor adds Defense, and kit adds kitBonus: a plate carrier insert to
 * Defense, which it also holds as its defense, and other kit to its move. Its name and card line
 * live in the content folder, in gear/<file>.json.
 */
final class GearItem
{
    /**
     * @param string $file The content file that holds its name and card: gear/<file>.json.
     * @param int $level The level a player needs to wear it.
     * @param int|null $tier A weapon's or armor's tier. Null for kit and boss gear.
     * @param Faction|null $faction The side a drop comes from. Null for Dutch's gear and kit.
     * @param KitKind|null $kit Kit's kind. Null for a weapon or armor.
     * @param int|null $grade Kit's grade. Null for a weapon or armor.
     * @param int $kitBonus What kit adds to its move: see KitKind.
     * @param bool $boss True for boss gear (decision 64): a boss win gives it. Dutch doesn't sell
     *     it or buy it, and it can't be left behind.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $file,
        public readonly Slot $slot,
        public readonly int $level,
        public readonly int $attack = 0,
        public readonly int $defense = 0,
        public readonly ?int $tier = null,
        public readonly ?Faction $faction = null,
        public readonly ?KitKind $kit = null,
        public readonly ?int $grade = null,
        public readonly int $kitBonus = 0,
        public readonly bool $boss = false,
    ) {
    }

    /**
     * True for boss gear: Dutch doesn't sell it or buy it, and it can't be left behind.
     */
    public function isBoss(): bool
    {
        return $this->boss;
    }

    /**
     * True for an item a beaten enemy dropped, a faction's gear.
     */
    public function isDrop(): bool
    {
        return $this->faction !== null;
    }

    /**
     * True when a player of this level can wear it.
     */
    public function wearableAt(int $level): bool
    {
        return $level >= $this->level;
    }
}
