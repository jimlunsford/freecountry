<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

use FreeCountry\Game\Faction;

/**
 * One item as config/gear.php gives it: its content file, its slot, and its tier or its kit kind
 * and grade. A drop names its faction. Armory turns it into a GearItem, with the level and numbers
 * from config/balance.php.
 */
final class GearSpec
{
    /**
     * @param string $file The content file that holds its name and card: gear/<file>.json.
     * @param int|null $tier For a weapon or armor, 1 to the last tier.
     * @param Faction|null $faction For a drop, the side that carries it. Null for Dutch's gear.
     * @param KitKind|null $kit For kit, its kind.
     * @param int|null $grade For kit, 1 to the kind's last grade.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $file,
        public readonly Slot $slot,
        public readonly ?int $tier = null,
        public readonly ?Faction $faction = null,
        public readonly ?KitKind $kit = null,
        public readonly ?int $grade = null,
    ) {
    }
}
