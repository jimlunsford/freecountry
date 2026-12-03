-- Verification links that were used, kept until they would have expired.
--
-- Pressing the button on a verification link moves its row here from verification_tokens.
-- Opening that link again then says the email is already confirmed, instead of "Link expired".
-- A row here never confirms an email and never logs anyone in.
-- The previous release doesn't read this table, so after a rollback a used link is simply gone,
-- as it was before.
-- Only a SHA-256 hash of the token is stored. Times are UTC.

CREATE TABLE used_verification_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    player_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    used_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY used_verification_tokens_token_hash (token_hash),
    KEY used_verification_tokens_player (player_id),
    KEY used_verification_tokens_expires (expires_at),
    CONSTRAINT used_verification_tokens_player FOREIGN KEY (player_id) REFERENCES players (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
