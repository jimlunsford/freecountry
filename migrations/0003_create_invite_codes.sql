-- Invite codes. Sign-up is invite-only while the game is being built.
--
-- Only a SHA-256 hash of each code is stored, so a copy of the database holds no usable code.
-- hint is the first four characters, so a list can tell codes apart. note says who it is for.
-- A code is spent (used_at, used_by) only when an account is actually created.
-- Times are UTC.

CREATE TABLE invite_codes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    hint CHAR(4) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    note VARCHAR(100) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    used_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY invite_codes_code_hash (code_hash),
    KEY invite_codes_used_by (used_by),
    CONSTRAINT invite_codes_used_by FOREIGN KEY (used_by) REFERENCES players (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
