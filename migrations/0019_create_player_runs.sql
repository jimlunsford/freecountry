-- The boss runs (decisions 48, 49 and 62 to 64): Bakalar, then City Hall.
--
-- player_runs holds one row a player, made the first time they start a run: the run they are on or
-- played last. run_id names it, by its id in config/story.php.
-- serial counts the player's run actions, across every run they start. Every run form carries it, so a
-- double tap, a resent form or a second tab changes nothing.
-- status is "open" while the run goes on, then "won" or "lost". A run ends only in a win or a loss.
-- step is the step of the run the player stands on, from 0: its cards in order, one a screen, each
-- fight right after the card it follows (config/story.php, fights_after).
-- fight holds the step's fight as JSON, the way patrols.fight holds a fight, from its start until the
-- player moves on from its result. It is NULL on a card.
-- next_signature is the dev tools' "the next boss turn is the signature move", for a boss fight that
-- hasn't started yet. It is always 0 in production, where the dev tools don't exist.
-- xp, supplies, level_from and level_to are what the run's end did, for its result screen: a win's XP
-- and supplies and the level-up it brought, or a loss's carried supplies, as a negative number.
-- gear_item and gear_status are the boss gear a win gave: "packed" or "worn", or "waiting" while a
-- full pack holds it (decision 64). wind is the second wind the win gave: "boss", or "holding-two"
-- when the player already held the most.
-- board_jobs, board_pay and board_wind are what the latest finished fight of the run did on the
-- safehouse board, as on patrols.
-- player_story.city_hall_beaten is the City Hall boss's flag, as bakalar_beaten is Bakalar's. Columbus
-- is freed once it is set.
-- The release before doesn't read any of this, its INSERTs leave the new column at its default, and
-- deleting a player cascades to the new table, so a rollback keeps working. With a run open, the
-- release before doesn't know it is: the player sees the town and can patrol, heal and shop, and the
-- run waits, as it stood, until this release is back. Times are UTC.

CREATE TABLE player_runs (
    player_id INT UNSIGNED NOT NULL,
    run_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    serial INT UNSIGNED NOT NULL DEFAULT 0,
    status VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    step TINYINT UNSIGNED NOT NULL DEFAULT 0,
    fight LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    next_signature TINYINT(1) NOT NULL DEFAULT 0,
    xp INT UNSIGNED NOT NULL DEFAULT 0,
    supplies INT NOT NULL DEFAULT 0,
    level_from TINYINT UNSIGNED NULL,
    level_to TINYINT UNSIGNED NULL,
    gear_item VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    gear_status VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NULL,
    wind VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NULL,
    board_jobs VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
    board_pay INT UNSIGNED NULL,
    board_wind VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NULL,
    started_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (player_id),
    CONSTRAINT player_runs_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE,
    CONSTRAINT player_runs_status CHECK (status IN ('open', 'won', 'lost')),
    CONSTRAINT player_runs_fight CHECK (fight IS NULL OR JSON_VALID(fight)),
    CONSTRAINT player_runs_gear CHECK ((gear_item IS NULL AND gear_status IS NULL) OR (gear_item IS NOT NULL AND gear_status IN ('waiting', 'packed', 'worn'))),
    CONSTRAINT player_runs_level CHECK ((level_from IS NULL AND level_to IS NULL) OR (level_from IS NOT NULL AND level_to IS NOT NULL)),
    CONSTRAINT player_runs_board CHECK ((board_jobs IS NULL AND board_pay IS NULL AND board_wind IS NULL) OR (board_jobs IS NOT NULL AND board_pay IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

ALTER TABLE player_story
    ADD COLUMN city_hall_beaten TINYINT(1) NOT NULL DEFAULT 0 AFTER bakalar_beaten;
