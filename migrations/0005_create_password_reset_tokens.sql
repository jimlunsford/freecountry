-- Password reset links. Each works once and expires after one hour.
--
-- Only a SHA-256 hash of the token is stored. The token itself exists only in the email.
-- A used link is deleted, along with every other reset link for that player. Times are UTC.

CREATE TABLE password_reset_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY password_reset_tokens_token_hash (token_hash),
    KEY password_reset_tokens_player (player_id),
    KEY password_reset_tokens_expires (expires_at),
    CONSTRAINT password_reset_tokens_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
