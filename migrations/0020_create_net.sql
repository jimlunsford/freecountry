-- The radio net (Phase 5, prompt 1, decisions 70 to 86): posts, replies, reactions, follows, and what
-- each player has seen of their replies.
--
-- net_posts holds every post and reply. parent_id is NULL for a post, and the post's id for a reply:
-- replies sit one level deep under a post, oldest first (decision 70). parent_player_id is the post's
-- player, kept on each reply so the reply alerts are one indexed count (decision 78).
-- player_id is the player who sent it, or the player the game posted it for. It is NULL once their
-- account is deleted, and the post or reply then shows the deleted line, with no words and no name.
-- event is an event post's kind, by its id in config/net.php, and NULL for a player's own post. pick
-- is a roll of the dice that chooses its line, the way a fight's seed chooses its log lines
-- (Content\Lines::pick()), so a reload shows the same line. level is a level-up's new level.
-- body is what the player sent: plain text, line breaks kept, at most 280 characters (decision 73).
-- It is empty for an event post, and once the post is deleted.
-- status is "live", or "deleted" once its player deletes it (decision 80). Phase 5, prompt 3 uses
-- "hidden", for a post three players reported (decision 83), and "removed", for one the moderator
-- took down (decision 84). No release writes those two yet.
-- form_id is the write form's one-time id, so a double tap or a resent form sends once. Event posts
-- have none.
--
-- net_reactions holds each player's one reaction on a post or reply (decision 81), by the reaction's
-- id in config/net.php. net_follows holds who follows whom: one way, no approval.
--
-- player_net holds a player's net row, made the first time they use the net: seen_reply_id, the
-- newest reply under their posts they have seen, for the reply alerts, and event_posts, their event
-- posts setting, on by default (Phase 5, prompt 3 puts the switch in Settings). limits_from is the
-- dev tools' "clear the wait and the day's count": what was sent before it doesn't count toward the
-- limits. It is always NULL in production, where the dev tools don't exist. Every net action locks
-- this row, last after the player's day, patrol, run, story and board.
--
-- The release before never reads these tables. Deleting a player cascades to their reactions,
-- follows and net row, and leaves their posts and replies with no player, which this release shows as
-- the deleted line, so a rollback keeps working. Times are UTC.

CREATE TABLE net_posts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NULL,
    parent_id BIGINT UNSIGNED NULL,
    parent_player_id INT UNSIGNED NULL,
    event VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
    pick INT UNSIGNED NULL,
    level TINYINT UNSIGNED NULL,
    body TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    status VARCHAR(8) CHARACTER SET ascii COLLATE ascii_bin NOT NULL DEFAULT 'live',
    form_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    created_at DATETIME NOT NULL,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY net_posts_form (player_id, form_id),
    KEY net_posts_thread (parent_id, id),
    KEY net_posts_player (player_id, parent_id, id),
    KEY net_posts_sent (player_id, created_at),
    KEY net_posts_alerts (parent_player_id, id),
    CONSTRAINT net_posts_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE SET NULL,
    CONSTRAINT net_posts_parent FOREIGN KEY (parent_id) REFERENCES net_posts (id) ON DELETE CASCADE,
    CONSTRAINT net_posts_parent_player FOREIGN KEY (parent_player_id) REFERENCES players (id) ON DELETE SET NULL,
    CONSTRAINT net_posts_status CHECK (status IN ('live', 'deleted', 'hidden', 'removed')),
    CONSTRAINT net_posts_event CHECK ((event IS NULL AND pick IS NULL AND level IS NULL) OR (event IS NOT NULL AND pick IS NOT NULL AND form_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE net_reactions (
    post_id BIGINT UNSIGNED NOT NULL,
    player_id INT UNSIGNED NOT NULL,
    reaction VARCHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (post_id, player_id),
    KEY net_reactions_player (player_id),
    CONSTRAINT net_reactions_post FOREIGN KEY (post_id) REFERENCES net_posts (id) ON DELETE CASCADE,
    CONSTRAINT net_reactions_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE net_follows (
    follower_id INT UNSIGNED NOT NULL,
    followed_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (follower_id, followed_id),
    KEY net_follows_followed (followed_id, follower_id),
    CONSTRAINT net_follows_follower FOREIGN KEY (follower_id) REFERENCES players (id) ON DELETE CASCADE,
    CONSTRAINT net_follows_followed FOREIGN KEY (followed_id) REFERENCES players (id) ON DELETE CASCADE,
    CONSTRAINT net_follows_self CHECK (follower_id <> followed_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

CREATE TABLE player_net (
    player_id INT UNSIGNED NOT NULL,
    seen_reply_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    event_posts TINYINT(1) NOT NULL DEFAULT 1,
    limits_from DATETIME NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (player_id),
    CONSTRAINT player_net_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
