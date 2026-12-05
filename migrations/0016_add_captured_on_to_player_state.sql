-- Dutch's shop: the day a player last bought the captured piece.
--
-- Each game day Dutch has one captured faction piece on the shelf, the same side and slot for every
-- player, at each player's own tier. A player can buy it once a game day. captured_on holds the game
-- day they last bought one, or NULL for never. Buying it again that day is refused. The next game
-- day brings a new piece, and the old day no longer matches, so nothing needs clearing at 0400.
-- Everything else the shop changes lives in columns that already exist: supplies carried and
-- stashed in player_state, and the items in player_gear.
-- The previous release doesn't read captured_on, and its INSERTs leave it NULL, so a rollback keeps
-- working.

ALTER TABLE player_state
    ADD COLUMN captured_on DATE NULL AFTER drop_next_win;
