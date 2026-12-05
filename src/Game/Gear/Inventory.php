<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

/**
 * Everything one player owns: what they wear, one item a slot at most, and their pack, which holds
 * up to gear.pack_size items. Inventories reads it.
 */
final class Inventory
{
    /** @var list<OwnedItem> What the player carries but doesn't wear, oldest first. */
    public readonly array $pack;

    /** @var array<string, OwnedItem> Keyed by slot. */
    private readonly array $worn;

    /**
     * @param list<OwnedItem> $items Worn and packed, oldest first.
     * @param int $packSize How many items the pack holds.
     */
    public function __construct(array $items, public readonly int $packSize)
    {
        $worn = [];
        $pack = [];
        foreach ($items as $owned) {
            if ($owned->worn) {
                $worn[$owned->item->slot->value] = $owned;
            } else {
                $pack[] = $owned;
            }
        }
        $this->worn = $worn;
        $this->pack = $pack;
    }

    /**
     * Nothing owned and no pack.
     */
    public static function none(): self
    {
        return new self([], 0);
    }

    /**
     * The item worn in a slot, or null.
     */
    public function worn(Slot $slot): ?OwnedItem
    {
        return $this->worn[$slot->value] ?? null;
    }

    /**
     * What the player wears, for their numbers.
     */
    public function loadout(): Loadout
    {
        return new Loadout(
            $this->worn(Slot::Weapon)?->item,
            $this->worn(Slot::Armor)?->item,
            $this->worn(Slot::Kit)?->item,
        );
    }

    /**
     * The owned item with this row id, worn or packed, or null.
     */
    public function find(int $id): ?OwnedItem
    {
        foreach ([...array_values($this->worn), ...$this->pack] as $owned) {
            if ($owned->id === $id) {
                return $owned;
            }
        }

        return null;
    }

    /**
     * The pack's items for a slot, oldest first.
     *
     * @return list<OwnedItem>
     */
    public function packFor(Slot $slot): array
    {
        return array_values(array_filter($this->pack, static fn (OwnedItem $owned): bool => $owned->item->slot === $slot));
    }

    public function packCount(): int
    {
        return count($this->pack);
    }

    /**
     * True when the pack has no room for one more item.
     */
    public function packFull(): bool
    {
        return $this->packCount() >= $this->packSize;
    }
}
