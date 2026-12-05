-- The story path: invasion night, Harlan's briefings, the story events each player has found, and the
-- story event a patrol runs into.
--
-- player_story holds one row a player, made when they first move through invasion night. No row means
-- the night hasn't started: a new player, and every player from before this release, sees it on their
-- next visit and starts the story at set 1.
-- serial counts the player's story actions. Every story form carries it, so a double tap, a resent form
-- or a second tab changes nothing.
-- night_step is the step of invasion night the player is on: one a scene card, and one the guided
-- fight. night_fight holds the guided fight as JSON, the way patrols.fight holds a fight. It is scripted,
-- never rolled, and never touches the player's day.
-- night_done_at is when the player reported in, or NULL until then.
-- briefings_had counts Harlan's briefings the player has opened, in order. The order of the latest is
-- the current order, and the last one opens Bakalar. Each briefing's supply drop is paid when it opens.
-- bakalar_beaten is the "Bakalar beaten" flag that opens the last set. Phase 4, prompt 3 sets it; until
-- then only the dev tools do.
-- story_next is the dev tools' "the next patrol is a story event". It is always 0 in production, where
-- the dev tools don't exist.
-- player_story_events holds one row for each story event a player has found: the first time they made
-- its choice. id keeps the order they found them in, for the intel list.
-- patrols.story_event names the story event a patrol ran into. It counts only while story_serial matches
-- the patrol's serial: the release before doesn't know these columns, so a patrol it starts leaves them
-- behind under an older serial. A story patrol leaves event_id NULL, and an open story event is stored
-- as "done" with no choice, so the release before never asks the content for an event it doesn't have.
-- After a rollback an open story event simply ends unplayed, and it comes back on a later patrol.
-- The release before doesn't read any of this, its INSERTs leave the new columns at their defaults, and
-- deleting a player cascades to both new tables, so a rollback keeps working. Times are UTC.

CREATE TABLE player_story (
    player_id INT UNSIGNED NOT NULL,
    serial INT UNSIGNED NOT NULL DEFAULT 0,
    night_step TINYINT UNSIGNED NOT NULL DEFAULT 0,
    night_fight LONGTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
    night_done_at DATETIME NULL,
    briefings_had TINYINT UNSIGNED NOT NULL DEFAULT 0,
    bakalar_beaten TINYINT(1) NOT NULL DEFAULT 0,
    story_next TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (player_id),
    CONSTRAINT player_story_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE,
    CONSTRAINT player_story_night_fight CHECK (night_fight IS NULL OR JSON_VALID(night_fight))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE player_story_events (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NOT NULL,
    event_id VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    found_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY player_story_events_found (player_id, event_id),
    CONSTRAINT player_story_events_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

ALTER TABLE patrols
    ADD COLUMN story_event VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL AFTER drop_status,
    ADD COLUMN story_serial INT UNSIGNED NULL AFTER story_event,
    ADD CONSTRAINT patrols_story CHECK ((story_event IS NULL AND story_serial IS NULL) OR (story_event IS NOT NULL AND story_serial IS NOT NULL));
