-- The level-up a win brought, for the banner on the result screen.
--
-- level_from and level_to hold the player's level before and after the win, when the win crossed
-- an XP mark. Both are NULL otherwise. A win that crosses two marks holds both, and shows one banner
-- with the higher level. Levels earned before this column existed never show a banner: players get
-- them quietly, the first time the game sees them (see PlayerStates).
-- The previous release doesn't read these columns, and its INSERT leaves them at their defaults, so
-- a rollback keeps working.

ALTER TABLE patrols
    ADD COLUMN level_from TINYINT UNSIGNED NULL AFTER health,
    ADD COLUMN level_to TINYINT UNSIGNED NULL AFTER level_from,
    ADD CONSTRAINT patrols_level_up CHECK ((level_from IS NULL AND level_to IS NULL) OR level_to > level_from);
