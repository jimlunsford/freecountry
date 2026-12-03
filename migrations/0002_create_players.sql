-- Players. One row per account.
--
-- Players log in by email. The name is for display only.
-- email_key and name_key hold the lowercased forms, so the unique keys ignore capitals.
-- Only the birth month and year are stored, never a full date of birth.
-- session_epoch goes up when the password changes or a stolen token is spotted. Every session
-- remembers the number it started with, so a change ends every session at once.
-- Times are UTC.

CREATE TABLE players (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    email VARCHAR(254) NOT NULL,
    email_key VARCHAR(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    email_verified_at DATETIME NULL,
    password_hash VARCHAR(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    password_changed_at DATETIME NOT NULL,
    name VARCHAR(20) NOT NULL,
    name_key VARCHAR(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    birth_month TINYINT UNSIGNED NOT NULL,
    birth_year SMALLINT UNSIGNED NOT NULL,
    background VARCHAR(16) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    is_admin TINYINT(1) NOT NULL DEFAULT 0,
    session_epoch INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    last_login_at DATETIME NULL,
    last_login_ip VARCHAR(45) CHARACTER SET ascii COLLATE ascii_bin NULL,
    PRIMARY KEY (id),
    UNIQUE KEY players_email_key (email_key),
    UNIQUE KEY players_name_key (name_key),
    CONSTRAINT players_birth_month CHECK (birth_month BETWEEN 1 AND 12),
    CONSTRAINT players_background CHECK (background IN ('mechanic', 'nurse', 'hunter', 'cop', 'veteran', 'farmer', 'firefighter'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
