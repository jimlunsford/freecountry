-- The safehouse board and the second wind (decisions 52 and 53).
--
-- player_board holds one row a player, made the first time the board counts something for them or a
-- second wind changes.
-- full_boards counts the days the player finished every job on the board. Every fifth one gives a
-- second wind (second_wind.full_boards in config/balance.php), and the count goes on.
-- second_winds is how many second winds the player holds: at most second_wind.most_held.
-- second_wind_on is the game day the player last used one, or NULL: one a day.
-- dev_board and dev_board_on are the dev tools' "set today's board": the job ids, joined by commas, and
-- the game day they are for. They are always NULL in production, where the dev tools don't exist.
-- player_bounties holds each player's progress on a game day's jobs: one row for each job that has
-- counted something that day. done_at is when the job finished and paid, once. A day's first row
-- removes the rows of the days before: 0400 brings a new board, and unfinished jobs go away.
-- patrols.board_jobs names the jobs a patrol finished, joined by commas, board_pay is what they paid,
-- and board_wind is what a full board that gave a second wind, or would have, did: "board" when it
-- gave one, or "holding-two" when the player already held the most. They count only while
-- board_serial matches the patrol's serial, as story_event does: the release before doesn't know these
-- columns, so a patrol it starts leaves them behind under an older serial.
-- The release before doesn't read any of this, its INSERTs leave the new columns at their defaults, and
-- deleting a player cascades to both new tables, so a rollback keeps working. Times are UTC.

CREATE TABLE player_board (
    player_id INT UNSIGNED NOT NULL,
    full_boards INT UNSIGNED NOT NULL DEFAULT 0,
    second_winds TINYINT UNSIGNED NOT NULL DEFAULT 0,
    second_wind_on DATE NULL,
    dev_board VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL,
    dev_board_on DATE NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (player_id),
    CONSTRAINT player_board_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE,
    CONSTRAINT player_board_dev CHECK ((dev_board IS NULL AND dev_board_on IS NULL) OR (dev_board IS NOT NULL AND dev_board_on IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE player_bounties (
    player_id INT UNSIGNED NOT NULL,
    game_day DATE NOT NULL,
    job_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    progress INT UNSIGNED NOT NULL DEFAULT 0,
    done_at DATETIME NULL,
    PRIMARY KEY (player_id, game_day, job_id),
    CONSTRAINT player_bounties_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

ALTER TABLE patrols
    ADD COLUMN board_jobs VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER story_serial,
    ADD COLUMN board_pay INT UNSIGNED NULL AFTER board_jobs,
    ADD COLUMN board_wind VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER board_pay,
    ADD COLUMN board_serial INT UNSIGNED NULL AFTER board_wind,
    ADD CONSTRAINT patrols_board CHECK ((board_jobs IS NULL AND board_pay IS NULL AND board_wind IS NULL AND board_serial IS NULL) OR (board_jobs IS NOT NULL AND board_pay IS NOT NULL AND board_serial IS NOT NULL));
