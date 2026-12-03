-- Login attempts, for the login throttle. Kept for one day, then deleted.
--
-- Both columns are SHA-256 hashes: of the lowercased email typed, and of the network
-- (the IPv4 address, or the /64 for IPv6). No email or address is stored here in the clear.
-- Times are UTC.

CREATE TABLE login_attempts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    email_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    network_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    success TINYINT(1) NOT NULL,
    attempted_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY login_attempts_network (network_hash, attempted_at),
    KEY login_attempts_attempted (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
