<?php

declare(strict_types=1);

namespace FreeCountry\Game\Gear;

use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Support\Time;

/**
 * What players own, in player_gear: one row an item, with the slot it is worn in, or none for the
 * pack.
 *
 * Starting gear needs no scheduled job and no migration. The first time the game reads a player
 * without a weapon or armor on, it gives them Dutch's for their level's tier, worn. A new player
 * gets tier 1. A player from before gear existed gets the tier the gear stand-in gave them, so
 * nobody is weaker after the deploy than before. Weapon and armor are only ever swapped, never
 * taken off, so that happens once. The unique key on the worn slot makes two pages opened at once
 * grant it once.
 *
 * Every change runs in the caller's transaction, after PlayerStates::lock() has locked the
 * player's game day, then their patrol, then their gear (read() with $forUpdate). Item ids the game
 * no longer knows are left out: config/gear.php never renames or removes an id players can own.
 */
final class Inventories
{
    public function __construct(
        private readonly Database $db,
        private readonly Armory $armory,
    ) {
    }

    public function armory(): Armory
    {
        return $this->armory;
    }

    /**
     * What the player owns, with their starting gear granted if they have none on.
     *
     * @param int $level The player's level: their starting gear is Dutch's tier for it.
     * @param bool $forUpdate Lock the player's gear until the transaction ends.
     */
    public function of(int $playerId, int $level, \DateTimeInterface $now, bool $forUpdate = false): Inventory
    {
        $inventory = $this->read($playerId, $forUpdate);
        $granted = false;
        foreach ([Slot::Weapon, Slot::Armor] as $slot) {
            if ($inventory->worn($slot) === null) {
                $item = $this->armory->dutch($slot, $this->armory->rules()->tier($level));
                // Only fills a slot that is still empty, so two pages opened at once grant it once.
                $this->db->execute(
                    'INSERT INTO player_gear (player_id, item_id, worn, created_at) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id',
                    [$playerId, $item->id, $slot->value, Time::db($now)],
                );
                $granted = true;
            }
        }

        return $granted ? $this->read($playerId, $forUpdate) : $inventory;
    }

    /**
     * Add an item to the player's gear: worn in its slot, or in the pack when $worn is false. A worn
     * item's slot must be empty. Returns the new row id.
     */
    public function add(int $playerId, GearItem $item, bool $worn, \DateTimeInterface $now): int
    {
        $this->db->execute(
            'INSERT INTO player_gear (player_id, item_id, worn, created_at) VALUES (?, ?, ?, ?)',
            [$playerId, $item->id, $worn ? $item->slot->value : null, Time::db($now)],
        );

        return $this->db->lastInsertId();
    }

    /**
     * Wear an item in its slot, and put what was there, if anything, in the pack. Both must be the
     * player's, as the caller read them in this transaction.
     */
    public function wear(int $playerId, OwnedItem $on, ?OwnedItem $off): void
    {
        // The old item leaves the slot first: the unique key allows one item a slot.
        if ($off !== null) {
            $this->db->execute('UPDATE player_gear SET worn = NULL WHERE id = ? AND player_id = ?', [$off->id, $playerId]);
        }
        $this->db->execute('UPDATE player_gear SET worn = ? WHERE id = ? AND player_id = ?', [$on->item->slot->value, $on->id, $playerId]);
    }

    /**
     * Take worn kit off, into the pack. Only kit: a player always wears a weapon and armor, which
     * can only be swapped.
     */
    public function takeOff(int $playerId, OwnedItem $kit): void
    {
        $this->db->execute(
            'UPDATE player_gear SET worn = NULL WHERE id = ? AND player_id = ? AND worn = ?',
            [$kit->id, $playerId, Slot::Kit->value],
        );
    }

    /**
     * Leave an item behind: it is gone for good. Only from the pack.
     */
    public function leave(int $playerId, OwnedItem $item): void
    {
        $this->db->execute('DELETE FROM player_gear WHERE id = ? AND player_id = ? AND worn IS NULL', [$item->id, $playerId]);
    }

    /**
     * Leave everything in the pack behind. Worn gear stays. Returns how many items went.
     */
    public function emptyPack(int $playerId): int
    {
        return $this->db->execute('DELETE FROM player_gear WHERE player_id = ? AND worn IS NULL', [$playerId]);
    }

    private function read(int $playerId, bool $forUpdate): Inventory
    {
        $rows = $this->db->fetchAll(
            'SELECT id, item_id, worn FROM player_gear WHERE player_id = ? ORDER BY id' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$playerId],
        );

        $items = [];
        foreach ($rows as $row) {
            $item = $this->armory->find(Row::string($row, 'item_id'));
            $worn = Row::nullableString($row, 'worn');
            // An id the game no longer knows, or one worn in another slot than its own, is left out.
            if ($item === null || ($worn !== null && $worn !== $item->slot->value)) {
                continue;
            }
            $items[] = new OwnedItem(Row::int($row, 'id'), $item, $worn !== null);
        }

        return new Inventory($items, $this->armory->rules()->packSize);
    }
}
