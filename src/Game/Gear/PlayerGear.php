<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

use FreeCountry\Database\Database;
use FreeCountry\Game\Patrol\DropStatus;
use FreeCountry\Game\Patrol\Patrol;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Support\Logger;

/**
 * What a player does with their gear: wear an item from the pack in place of what they wear, take
 * their kit off, leave an item from the pack behind, and wear, pack or leave a win's drop. Gear
 * never breaks, and only the player ever loses it, by leaving it or selling it to Dutch.
 *
 * Gear changes only between patrols: nothing moves while a fight or an event is open. A player
 * can't wear an item above their level. The pack holds gear.pack_size items: wearing a drop puts
 * what was worn in the pack, and taking kit off puts the kit there, so both need room.
 *
 * Each action runs in one transaction that locks the player's game day, then their patrol, then
 * their gear (PlayerStates::lock()), the order every action locks them in. Its form carries what
 * the page showed: the item's row id and item id, what was worn in the slot, and for a drop the
 * patrol's serial. A form for anything else is refused, so a resent form, a double tap or a second
 * tab can't copy an item, lose one or wear one twice.
 */
final class PlayerGear
{
    public function __construct(
        private readonly Database $db,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly Logger $logger,
    ) {
    }

    public function armory(): Armory
    {
        return $this->states->armory();
    }

    /**
     * Why gear can't change now, or null when it can.
     */
    public function blocked(PlayerState $state, ?Patrol $latest): ?GearRefusal
    {
        return match (true) {
            $latest?->status === PatrolStatus::Fight => GearRefusal::FightOpen,
            $latest?->status === PatrolStatus::Event => GearRefusal::EventOpen,
            $state->runOpen => GearRefusal::RunOpen,
            default => null,
        };
    }

    /**
     * Wear an item from the pack. What was worn in its slot goes in the pack.
     *
     * @param int $itemRow The pack item's row id, as the page showed it.
     * @param string $itemId Its item id, as the page showed it.
     * @param int $wornRow The row id of what the page showed worn in the item's slot, 0 for nothing.
     * @throws GearRefused
     */
    public function wear(int $playerId, int $itemRow, string $itemId, int $wornRow, \DateTimeImmutable $now): Inventory
    {
        return $this->act($playerId, $now, function (PlayerState $state) use ($playerId, $itemRow, $itemId, $wornRow): array {
            $inventory = $state->inventory;
            $on = $inventory->find($itemRow);
            if ($on === null || $on->worn || $on->item->id !== $itemId) {
                throw new GearRefused(GearRefusal::GearStale);
            }
            $off = $inventory->worn($on->item->slot);
            if (($off->id ?? 0) !== $wornRow) {
                throw new GearRefused(GearRefusal::GearStale);
            }
            if (!$on->item->wearableAt($state->level)) {
                throw new GearRefused(GearRefusal::AboveLevel);
            }

            $this->states->inventories()->wear($playerId, $on, $off);

            return ['wear', $on->item, $off?->item];
        });
    }

    /**
     * Take the worn kit off, into the pack, when the pack has room. Only kit: a weapon or armor can
     * only be swapped, so a player always wears both.
     *
     * @param int $itemRow The worn kit's row id, as the page showed it.
     * @param string $itemId Its item id, as the page showed it.
     * @throws GearRefused
     */
    public function takeOff(int $playerId, int $itemRow, string $itemId, \DateTimeImmutable $now): Inventory
    {
        return $this->act($playerId, $now, function (PlayerState $state) use ($playerId, $itemRow, $itemId): array {
            $inventory = $state->inventory;
            $kit = $inventory->find($itemRow);
            if ($kit === null || !$kit->worn || $kit->item->slot !== Slot::Kit || $kit->item->id !== $itemId) {
                throw new GearRefused(GearRefusal::GearStale);
            }
            if ($inventory->packFull()) {
                throw new GearRefused(GearRefusal::PackFull);
            }

            $this->states->inventories()->takeOff($playerId, $kit);

            return ['take-off', $kit->item, null];
        });
    }

    /**
     * Leave an item from the pack behind. It is gone for good. Worn gear can't be left: it can
     * only be swapped. Boss gear can't be left at all (decision 64).
     *
     * @param int $itemRow The pack item's row id, as the page showed it.
     * @param string $itemId Its item id, as the page showed it.
     * @throws GearRefused
     */
    public function leave(int $playerId, int $itemRow, string $itemId, \DateTimeImmutable $now): Inventory
    {
        return $this->act($playerId, $now, function (PlayerState $state) use ($playerId, $itemRow, $itemId): array {
            $item = $state->inventory->find($itemRow);
            if ($item === null || $item->worn || $item->item->id !== $itemId) {
                throw new GearRefused(GearRefusal::GearStale);
            }
            if ($item->item->isBoss()) {
                throw new GearRefused(GearRefusal::BossGear);
            }

            $this->states->inventories()->leave($playerId, $item);

            return ['leave', $item->item, null];
        });
    }

    /**
     * Wear, pack or leave the drop waiting on the player's latest patrol. Wearing it puts what was
     * worn in the pack.
     *
     * @param int $serial The serial of the patrol the page showed the drop on.
     * @param string $itemId The drop's item id, as the page showed it.
     * @param DropStatus $take Worn, Packed or Left.
     * @param int $wornRow The row id of what the page showed worn in the drop's slot, 0 for nothing.
     *     Only wearing checks it.
     * @throws GearRefused
     */
    public function takeDrop(int $playerId, int $serial, string $itemId, DropStatus $take, int $wornRow, \DateTimeImmutable $now): Inventory
    {
        if ($take === DropStatus::Waiting) {
            throw new \InvalidArgumentException('A drop is worn, packed or left.');
        }

        return $this->act($playerId, $now, function (PlayerState $state, ?Patrol $patrol) use ($playerId, $serial, $itemId, $take, $wornRow, $now): array {
            if ($patrol === null || $patrol->serial !== $serial || !$patrol->dropWaiting() || $patrol->drop?->itemId !== $itemId) {
                throw new GearRefused(GearRefusal::DropStale);
            }
            $item = $this->armory()->find($itemId) ?? throw new GearRefused(GearRefusal::DropStale);
            $inventory = $state->inventory;
            $inventories = $this->states->inventories();
            $off = null;

            if ($take === DropStatus::Worn) {
                $off = $inventory->worn($item->slot);
                if (($off->id ?? 0) !== $wornRow) {
                    throw new GearRefused(GearRefusal::GearStale);
                }
                if (!$item->wearableAt($state->level)) {
                    throw new GearRefused(GearRefusal::AboveLevel);
                }
                if ($off !== null && $inventory->packFull()) {
                    throw new GearRefused(GearRefusal::PackFull);
                }
                $row = $inventories->add($playerId, $item, false, $now);
                $inventories->wear($playerId, new OwnedItem($row, $item, false), $off);
            } elseif ($take === DropStatus::Packed) {
                if ($inventory->packFull()) {
                    throw new GearRefused(GearRefusal::PackFull);
                }
                $inventories->add($playerId, $item, false, $now);
            }

            $this->patrols->settleDrop($patrol, $take, $now);

            return ['drop-' . $take->value, $item, $off?->item];
        });
    }

    // The dev tools -------------------------------------------------------------------------------

    /**
     * Put an item in the player's pack, at any level. Refused when the pack is full.
     */
    public function give(int $playerId, string $itemId, \DateTimeImmutable $now): Inventory
    {
        $item = $this->armory()->find($itemId) ?? throw new \InvalidArgumentException(sprintf('No item has the id "%s".', $itemId));

        return $this->db->transaction(function () use ($playerId, $item, $now): Inventory {
            $state = $this->states->lock($playerId, $now);
            if ($state->inventory->packFull()) {
                throw new \InvalidArgumentException(sprintf('Your pack is full: %1$d of %1$d.', $state->inventory->packSize));
            }
            $this->states->inventories()->add($playerId, $item, false, $now);

            return $this->states->inventories()->of($playerId, $state->level, $now, true);
        });
    }

    /**
     * Leave everything in the pack behind. Worn gear stays. Returns how many items went.
     */
    public function emptyPack(int $playerId, \DateTimeImmutable $now): int
    {
        return $this->db->transaction(function () use ($playerId, $now): int {
            $this->states->lock($playerId, $now);

            return $this->states->inventories()->emptyPack($playerId);
        });
    }

    /**
     * Lock, check, change and log. The change closure gets the locked state and patrol, throws
     * GearRefused to refuse, and returns the action's name, the item it was about and the item that
     * came off, for the log.
     *
     * @param \Closure(PlayerState, ?Patrol): array{string, GearItem, GearItem|null} $change
     * @throws GearRefused
     */
    private function act(int $playerId, \DateTimeImmutable $now, \Closure $change): Inventory
    {
        return $this->db->transaction(function () use ($playerId, $now, $change): Inventory {
            $state = $this->states->lock($playerId, $now);
            $patrol = $this->patrols->lockLatest($playerId);
            $refusal = $this->blocked($state, $patrol);
            if ($refusal !== null) {
                throw new GearRefused($refusal);
            }

            [$action, $item, $off] = $change($state, $patrol);
            $inventory = $this->states->inventories()->of($playerId, $state->level, $now, true);

            // One line for every action, for balance checks. No names, no emails.
            $this->logger->info('Gear', [
                'player_id' => $playerId,
                'level' => $state->level,
                'action' => $action,
                'item' => $item->id,
                'off' => $off?->id,
                'pack' => $inventory->packCount(),
            ]);

            return $inventory;
        });
    }
}
