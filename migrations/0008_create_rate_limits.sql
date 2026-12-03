-- Rate limit records: one row each time a limited action happens, such as sending a
-- verification or reset email. Kept for two days, then deleted.
--
-- scope names the action. subject_hash is a SHA-256 hash of who did it (an email, an account
-- or a network), so nothing personal is stored in the clear. Times are UTC.

CREATE TABLE rate_limits (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    scope VARCHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    subject_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY rate_limits_lookup (scope, subject_hash, created_at),
    KEY rate_limits_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
