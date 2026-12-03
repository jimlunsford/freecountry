-- Tracks which migrations have run. bin/migrate creates this table first,
-- then records every migration here, including this one.
--
-- Rules for migration files:
--   * Name: four digits, an underscore, lowercase words: 0002_create_players.sql
--   * End every statement with a semicolon at the end of a line.
--   * Never edit a migration after it has run on a server. Add a new one instead.
--   * Times are stored in UTC.

CREATE TABLE schema_migrations (
    migration VARCHAR(191) NOT NULL,
    checksum CHAR(64) NOT NULL,
    applied_at DATETIME NOT NULL,
    PRIMARY KEY (migration)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
