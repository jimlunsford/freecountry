<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Support\Time;

/**
 * Each player's game day: patrols left, health, carried supplies, level, and whether they are
 * out until 0400 after a loss. Stored in player_state, one row a player.
 *
 * The daily reset needs no scheduled job. The first time the game sees a player in a new game
 * day, current() rolls their day over: patrols refill, health goes to full and the
 * out-until-0400 lock lifts. Carried supplies stay carried. A player who skips days rolls over
 * once, straight to today.
 *
 * The methods below current() are the dev tools. Each one starts by rolling the day over, if
 * one is due, so a tool never works on yesterday's state.
 */
final class PlayerStates
{
    private const COLUMNS = 'player_id, game_day, day_offset, level, health, supplies, patrols_left, out_until_reset';

    /** The most supplies a row can hold: the limit of the INT UNSIGNED column. */
    private const MAX_SUPPLIES = 4294967295;

    /** The furthest the dev tools can move a player ahead: the limit of the SMALLINT UNSIGNED column. */
    private const MAX_DAY_OFFSET = 65535;

    public function __construct(
        private readonly Database $db,
        private readonly GameClock $clock,
        private readonly Balance $balance,
    ) {
    }

    /**
     * The player's state in their current game day. Makes it on the first visit and rolls it
     * over when a daily reset has passed since the game last saw them.
     */
    public function current(int $playerId, \DateTimeInterface $now): PlayerState
    {
        $row = $this->row($playerId);
        if ($row === null) {
            $this->db->execute(
                'INSERT INTO player_state (player_id, game_day, level, health, supplies, patrols_left, created_at, updated_at)'
                . ' VALUES (?, ?, 1, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE player_id = player_id',
                [
                    $playerId,
                    $this->clock->day($now),
                    $this->maxHealth(),
                    $this->balance->int('economy.starting_supplies'),
                    $this->patrolsPerDay(),
                    Time::db($now),
                    Time::db($now),
                ],
            );
            $row = $this->mustRow($playerId);
        }

        $today = GameClock::addDays($this->clock->day($now), Row::int($row, 'day_offset'));
        if (GameClock::daysBetween(Row::string($row, 'game_day'), $today) > 0) {
            // Only rolls over a day that is still behind, so two pages opened at once reset it once.
            $this->db->execute(
                'UPDATE player_state SET game_day = ?, health = ?, patrols_left = ?, out_until_reset = 0, updated_at = ?'
                . ' WHERE player_id = ? AND game_day < ?',
                [$today, $this->maxHealth(), $this->patrolsPerDay(), Time::db($now), $playerId, $today],
            );
            $row = $this->mustRow($playerId);
        }

        return $this->state($row);
    }

    // The dev tools --------------------------------------------------------------------------

    /**
     * Roll the player's day over now, as if 0400 had come. Their game day moves one day ahead
     * of the clock and stays ahead: later resets still come at 0400.
     */
    public function jumpToNextDay(int $playerId, \DateTimeInterface $now): PlayerState
    {
        $state = $this->current($playerId, $now);
        if ($state->dayOffset >= self::MAX_DAY_OFFSET) {
            throw new \InvalidArgumentException('Your game day is as far ahead as it can go.');
        }
        $this->db->execute(
            'UPDATE player_state SET game_day = ?, day_offset = day_offset + 1, health = ?, patrols_left = ?,'
            . ' out_until_reset = 0, updated_at = ? WHERE player_id = ?',
            [GameClock::addDays($state->gameDay, 1), $state->maxHealth, $state->patrolsPerDay, Time::db($now), $playerId],
        );

        return $this->current($playerId, $now);
    }

    /**
     * Put the player's game day back on the clock's day, undoing every jump. Nothing else
     * changes, and their next reset comes at the next 0400.
     */
    public function backToTheClock(int $playerId, \DateTimeInterface $now): PlayerState
    {
        $this->current($playerId, $now);
        $this->db->execute(
            'UPDATE player_state SET game_day = ?, day_offset = 0, updated_at = ? WHERE player_id = ?',
            [$this->clock->day($now), Time::db($now), $playerId],
        );

        return $this->current($playerId, $now);
    }

    public function setHealth(int $playerId, int $health, \DateTimeInterface $now): PlayerState
    {
        $state = $this->current($playerId, $now);
        self::check($health, 0, $state->maxHealth, 'Health');

        return $this->update($playerId, 'health = ?', [$health], $now);
    }

    public function addSupplies(int $playerId, int $supplies, \DateTimeInterface $now): PlayerState
    {
        $state = $this->current($playerId, $now);
        self::check($supplies, 1, self::MAX_SUPPLIES - $state->supplies, 'Supplies');

        return $this->update($playerId, 'supplies = supplies + ?', [$supplies], $now);
    }

    public function setPatrolsLeft(int $playerId, int $patrols, \DateTimeInterface $now): PlayerState
    {
        $state = $this->current($playerId, $now);
        self::check($patrols, 0, $state->patrolsPerDay, 'Patrols left');

        return $this->update($playerId, 'patrols_left = ?', [$patrols], $now);
    }

    /**
     * Set the level. Stored now, used from Phase 3. Health stays as it is until the next reset.
     */
    public function setLevel(int $playerId, int $level, \DateTimeInterface $now): PlayerState
    {
        $this->current($playerId, $now);
        self::check($level, 1, $this->maxLevel(), 'Level');

        return $this->update($playerId, 'level = ?', [$level], $now);
    }

    public function setOutUntilReset(int $playerId, bool $out, \DateTimeInterface $now): PlayerState
    {
        $this->current($playerId, $now);

        return $this->update($playerId, 'out_until_reset = ?', [$out ? 1 : 0], $now);
    }

    /**
     * The highest level a player can reach.
     */
    public function maxLevel(): int
    {
        return $this->balance->int('player.max_level');
    }

    /**
     * Full health. Phase 3 adds health with each level.
     */
    public function maxHealth(): int
    {
        return $this->balance->int('player.max_health');
    }

    private function patrolsPerDay(): int
    {
        return $this->balance->int('patrol.per_day');
    }

    /**
     * @param list<int> $values
     */
    private function update(int $playerId, string $set, array $values, \DateTimeInterface $now): PlayerState
    {
        $this->db->execute(
            'UPDATE player_state SET ' . $set . ', updated_at = ? WHERE player_id = ?',
            [...$values, Time::db($now), $playerId],
        );

        return $this->current($playerId, $now);
    }

    private static function check(int $value, int $min, int $max, string $what): void
    {
        if ($value < $min || $value > $max) {
            throw new \InvalidArgumentException(sprintf('%s must be %d to %d.', $what, $min, $max));
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(int $playerId): ?array
    {
        return $this->db->fetchOne('SELECT ' . self::COLUMNS . ' FROM player_state WHERE player_id = ?', [$playerId]);
    }

    /**
     * @return array<string, mixed>
     */
    private function mustRow(int $playerId): array
    {
        return $this->row($playerId) ?? throw new \RuntimeException(sprintf('No game state for player %d.', $playerId));
    }

    /**
     * The row as a state. Health, patrols and level are capped at the balance file's limits, so
     * lowering a limit never shows a player more than full before their next new day.
     *
     * @param array<string, mixed> $row
     */
    private function state(array $row): PlayerState
    {
        return new PlayerState(
            Row::int($row, 'player_id'),
            Row::string($row, 'game_day'),
            Row::int($row, 'day_offset'),
            min(Row::int($row, 'level'), $this->maxLevel()),
            min(Row::int($row, 'health'), $this->maxHealth()),
            $this->maxHealth(),
            Row::int($row, 'supplies'),
            min(Row::int($row, 'patrols_left'), $this->patrolsPerDay()),
            $this->patrolsPerDay(),
            Row::int($row, 'out_until_reset') === 1,
        );
    }
}
