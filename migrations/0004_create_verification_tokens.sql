-- Email verification links. Each works once and expires after 24 hours.
--
-- Only a SHA-256 hash of the token is stored. The token itself exists only in the email.
-- A used link is deleted. Times are UTC.

CREATE TABLE verification_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY verification_tokens_token_hash (token_hash),
    KEY verification_tokens_player (player_id),
    KEY verification_tokens_expires (expires_at),
    CONSTRAINT verification_tokens_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
