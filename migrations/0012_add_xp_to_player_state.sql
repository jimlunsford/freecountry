-- XP each player has won. Stored now; levels and the level-up banner come in Phase 3.
-- The previous release doesn't read this column, and its INSERT leaves it at the default, so a
-- rollback keeps working.

ALTER TABLE player_state ADD COLUMN xp INT UNSIGNED NOT NULL DEFAULT 0 AFTER level;
