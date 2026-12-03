-- Remember-me tokens: one per logged-in device, so a device stays logged in for 30 days.
--
-- The cookie holds "selector:validator". The selector finds the row. Only a SHA-256 hash of the
-- validator is stored, so a copy of the database can't log anyone in.
-- A token is replaced every time it is used. The old row stays, marked replaced_at, until it
-- expires: if that old token ever comes back, it was copied, and every token for the player ends.
-- Times are UTC.

CREATE TABLE remember_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NOT NULL,
    selector CHAR(24) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    validator_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    replaced_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY remember_tokens_selector (selector),
    KEY remember_tokens_player (player_id),
    KEY remember_tokens_expires (expires_at),
    CONSTRAINT remember_tokens_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
