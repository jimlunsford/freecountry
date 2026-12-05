-- Gear: what each player owns, the drop a win brought, fights won, and the dev tools' next-win drop.
--
-- player_gear holds one row for each item a player owns. item_id names the item in config/gear.php,
-- which gives its slot and its tier or grade. worn holds the slot the item is worn in, or NULL for
-- an item in the pack. The unique key allows one item worn in each slot and any number in the pack:
-- the game keeps the pack to gear.pack_size in config/balance.php. A player can own two of the same
-- item, so forms name an item by its row id.
-- Nothing here grants gear. The first time the game sees a player without a weapon or armor on, it
-- gives them Dutch's for their level's tier, worn: tier 1 for a new player, and for an existing
-- player the tier the gear stand-in gave them, so nobody is weaker after the deploy.
-- patrols.drop_item holds the item a win dropped, and drop_status what the player did with it:
-- "waiting" until they wear it, pack it or leave it, then "worn", "packed" or "left". A new patrol
-- waits until the drop isn't waiting.
-- player_state.fights_won counts wins from this release on, for the gear screen's record.
-- player_state.drop_next_win is the dev tools' "next win drops gear". It is always 0 in production,
-- where the dev tools don't exist.
-- The previous release doesn't read any of these, its INSERTs leave the new columns at their
-- defaults, and deleting a player cascades to player_gear, so a rollback keeps working.

CREATE TABLE player_gear (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NOT NULL,
    item_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    worn VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY player_gear_worn (player_id, worn),
    CONSTRAINT player_gear_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE,
    CONSTRAINT player_gear_slot CHECK (worn IS NULL OR worn IN ('weapon', 'armor', 'kit'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

ALTER TABLE patrols
    ADD COLUMN drop_item VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER level_to,
    ADD COLUMN drop_status VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER drop_item,
    ADD CONSTRAINT patrols_drop CHECK (
        (drop_item IS NULL AND drop_status IS NULL)
        OR (drop_item IS NOT NULL AND drop_status IN ('waiting', 'worn', 'packed', 'left'))
    );

ALTER TABLE player_state
    ADD COLUMN fights_won INT UNSIGNED NOT NULL DEFAULT 0 AFTER xp,
    ADD COLUMN drop_next_win TINYINT(1) NOT NULL DEFAULT 0 AFTER out_until_reset;
