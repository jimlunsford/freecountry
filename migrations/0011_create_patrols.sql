-- Each player's latest patrol: the one in progress, or the last one with its result.
--
-- One row a player. Starting a patrol replaces the row and adds one to serial, which counts the
-- player's patrols. Every patrol form carries the serial, and a fight's forms carry the round
-- too, so a double tap, a resent form or a second tab can never play a move twice.
-- status: "event" waits for a choice and "fight" is an open fight. "done" is an event that ended
-- without a fight. "won", "lost" and "fell-back" end a fight.
-- fight holds the fight as JSON: the enemy, its numbers and health, the round and the log. The
-- log holds line names and numbers, never the words.
-- xp, supplies and health hold what the patrol changed once it is over. supplies and health go
-- below 0 for a loss.
-- While a fight is open, the daily reset leaves the player's health alone (see PlayerStates).
-- The previous release doesn't read this table, so after a rollback it simply sits unused.
-- Times are UTC.

CREATE TABLE patrols (
    player_id INT UNSIGNED NOT NULL,
    serial INT UNSIGNED NOT NULL,
    risk VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    event_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    choice_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    sometimes TINYINT(1) NOT NULL DEFAULT 0,
    fight LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    xp INT UNSIGNED NOT NULL DEFAULT 0,
    supplies INT NOT NULL DEFAULT 0,
    health INT NOT NULL DEFAULT 0,
    started_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (player_id),
    CONSTRAINT patrols_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE,
    CONSTRAINT patrols_risk CHECK (risk IN ('quiet', 'patrol', 'hunt')),
    CONSTRAINT patrols_status CHECK (status IN ('event', 'fight', 'done', 'won', 'lost', 'fell-back')),
    CONSTRAINT patrols_fight CHECK (fight IS NULL OR JSON_VALID(fight))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
