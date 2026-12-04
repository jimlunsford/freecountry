-- Each player's game state: their game day and what is left of it.
--
-- A row is made the first time the game sees a player. game_day is the game day the row is for,
-- named by its date in game time: game day 2026-12-03 runs from 0400 Dec 3 to 0400 Dec 4,
-- Eastern. The first time the game sees a player in a later game day, it rolls the row over:
-- patrols refill, health goes to full and the out-until-0400 lock lifts. Carried supplies stay.
-- So the reset is right even if no scheduled job ever runs.
-- day_offset counts the days the dev tools moved this player ahead of the clock. It is always 0
-- in production, where the dev tools don't exist.
-- level is stored now and used from Phase 3.
-- The previous release doesn't read this table, so after a rollback it simply sits unused.
-- Times are UTC.

CREATE TABLE player_state (
    player_id INT UNSIGNED NOT NULL,
    game_day DATE NOT NULL,
    day_offset SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    level TINYINT UNSIGNED NOT NULL DEFAULT 1,
    health SMALLINT UNSIGNED NOT NULL,
    supplies INT UNSIGNED NOT NULL,
    patrols_left SMALLINT UNSIGNED NOT NULL,
    out_until_reset TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (player_id),
    CONSTRAINT player_state_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE,
    CONSTRAINT player_state_level CHECK (level >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
