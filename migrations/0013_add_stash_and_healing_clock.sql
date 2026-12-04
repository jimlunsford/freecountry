-- The stash, the healing clock, and the day a player came back after a loss.
--
-- stashed: supplies kept safe in the safehouse. A loss takes only carried supplies.
-- health_at: the healing clock. Natural healing counts from it, worked out when the game next sees
-- the player, the same lazy way the day rolls over. It moves to the time of every other change to
-- health, and it stands still while a fight is open or the player is out until 0400.
-- returned_on: the game day a player came back after a loss, until they first open the aid station
-- that day, so Reyes greets them once. The next reset clears it.
-- Existing rows start their healing clock now. Times are UTC: the database session runs in UTC.
-- The previous release doesn't read these columns, and its INSERT leaves them at their defaults, so
-- a rollback keeps working.

ALTER TABLE player_state
    ADD COLUMN stashed INT UNSIGNED NOT NULL DEFAULT 0 AFTER supplies,
    ADD COLUMN health_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER health,
    ADD COLUMN returned_on DATE NULL AFTER out_until_reset;
