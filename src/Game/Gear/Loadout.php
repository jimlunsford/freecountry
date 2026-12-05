<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

/**
 * What a player fights wearing: a weapon, armor and kit, each or none. The weapon adds Attack, the
 * armor Defense, and the kit its bonus: a plate carrier insert to Defense, other kit to its move.
 */
final class Loadout
{
    public function __construct(
        public readonly ?GearItem $weapon = null,
        public readonly ?GearItem $armor = null,
        public readonly ?GearItem $kit = null,
    ) {
        foreach ([Slot::Weapon->value => $weapon, Slot::Armor->value => $armor, Slot::Kit->value => $kit] as $slot => $item) {
            if ($item !== null && $item->slot->value !== $slot) {
                throw new \InvalidArgumentException(sprintf('%s is %s, not %s.', $item->id, $item->slot->value, $slot));
            }
        }
    }

    /**
     * No gear at all.
     */
    public static function none(): self
    {
        return new self();
    }

    /**
     * What the weapon adds to Attack.
     */
    public function attack(): int
    {
        return $this->weapon->attack ?? 0;
    }

    /**
     * What the armor and a plate carrier insert add to Defense.
     */
    public function defense(): int
    {
        return ($this->armor->defense ?? 0) + ($this->kit->defense ?? 0);
    }

    /**
     * What the kit adds to its move, when it is this kind. 0 otherwise.
     */
    public function kitBonus(KitKind $kind): int
    {
        return $this->kit !== null && $this->kit->kit === $kind ? $this->kit->kitBonus : 0;
    }

    /**
     * The item worn in a slot, or null.
     */
    public function in(Slot $slot): ?GearItem
    {
        return match ($slot) {
            Slot::Weapon => $this->weapon,
            Slot::Armor => $this->armor,
            Slot::Kit => $this->kit,
        };
    }

    /**
     * A copy with the item worn in its slot, in place of what was there.
     */
    public function with(GearItem $item): self
    {
        return new self(
            $item->slot === Slot::Weapon ? $item : $this->weapon,
            $item->slot === Slot::Armor ? $item : $this->armor,
            $item->slot === Slot::Kit ? $item : $this->kit,
        );
    }
}
