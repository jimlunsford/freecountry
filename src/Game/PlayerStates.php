<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Support\Time;

/**
 * Each player's game day: patrols left, health, carried and stashed supplies, level, XP, and
 * whether they are out until 0400 after a loss. Stored in player_state, one row a player.
 *
 * The daily reset needs no scheduled job. The first time the game sees a player in a new game
 * day, current() rolls their day over: patrols refill, health goes to full and the
 * out-until-0400 lock lifts. Supplies stay, carried and stashed. A player who skips days rolls
 * over once, straight to today. A fight left open keeps the player's health as it was: waiting
 * for the reset never dodges a loss.
 *
 * Natural healing needs no scheduled job either. health_at, the healing clock, holds when health
 * last changed, and every read adds the health that has come back since, at the rate in
 * config/balance.php. Nothing is stored until the player's state is next saved, which keeps the
 * part of a point still on its way. Health doesn't come back while a fight is open or while the
 * player is out until 0400: the clock starts again from the next save.
 *
 * Patrols, the aid station and the stash change the day inside a transaction: lock() reads the row
 * and holds it, save() writes it back. The methods below save() are the dev tools. Each one starts
 * by rolling the day over, if one is due, so a tool never works on yesterday's state.
 */
final class PlayerStates
{
    private const COLUMNS = 'player_id, game_day, day_offset, level, xp, health, health_at, supplies, stashed, patrols_left, out_until_reset';

    /**
     * Health at the reset: full, unless a fight is open. The reset UPDATEs pass full health
     * where the "?" is.
     */
    private const RESET_HEALTH = 'IF(EXISTS (SELECT 1 FROM patrols WHERE patrols.player_id = player_state.player_id'
        . " AND patrols.status = 'fight'), health, ?)";

    /**
     * What the reset sets, after the game day. The placeholders take full health, the time, the new
     * game day and the patrols a day. A player out until 0400 lost a fight, so they come back
     * today: returned_on is set before the lock lifts, because MariaDB sets columns left to right.
     */
    private const RESET = 'health = ' . self::RESET_HEALTH . ', health_at = ?, returned_on = IF(out_until_reset = 1, ?, NULL),'
        . ' patrols_left = ?, out_until_reset = 0';

    /** The most supplies a row can hold, carried or stashed: the limit of the INT UNSIGNED column. */
    public const MAX_SUPPLIES = 4294967295;

    /** The furthest the dev tools can move a player ahead: the limit of the SMALLINT UNSIGNED column. */
    private const MAX_DAY_OFFSET = 65535;

    private ?HealingRules $healing = null;

    public function __construct(
        private readonly Database $db,
        private readonly GameClock $clock,
        private readonly Balance $balance,
    ) {
    }

    /**
     * The player's state in their current game day, health as it stands now. Makes it on the
     * first visit and rolls it over when a daily reset has passed since the game last saw them.
     */
    public function current(int $playerId, \DateTimeInterface $now): PlayerState
    {
        $row = $this->freshRow($playerId, $now, false);

        return $this->state($row, $this->fightOpen($playerId, false), $now);
    }

    /**
     * Like current(), but the row stays locked until the transaction ends, so nothing else can
     * change the player's day in between. The player's patrol row is locked too, after it, the
     * order every action locks them in. Call it inside Database::transaction(), then save().
     */
    public function lock(int $playerId, \DateTimeInterface $now): PlayerState
    {
        // A plain read first makes the row, so the locking read always finds one.
        $this->freshRow($playerId, $now, false);
        $row = $this->freshRow($playerId, $now, true);

        return $this->state($row, $this->fightOpen($playerId, true), $now);
    }

    /**
     * Store health, supplies carried and stashed, patrols left, the lock and XP. Only for a state
     * from lock(), in the same transaction. Health from natural healing is stored too, and the
     * healing clock moves on with it.
     */
    public function save(PlayerState $state, \DateTimeInterface $now): void
    {
        $this->db->execute(
            'UPDATE player_state SET health = ?, health_at = ?, supplies = ?, stashed = ?, patrols_left = ?, out_until_reset = ?,'
            . ' xp = ?, updated_at = ? WHERE player_id = ? AND game_day = ?',
            [
                $state->health,
                Time::db($state->healingSince ?? $now),
                $state->supplies,
                $state->stashed,
                $state->patrolsLeft,
                $state->outUntilReset ? 1 : 0,
                $state->xp,
                Time::db($now),
                $state->playerId,
                $state->gameDay,
            ],
        );
    }

    /**
     * True the first time this is asked on the game day the player came back after a loss, and
     * never again: the aid station greets them once. Call it with the player's current game day.
     */
    public function takeReturn(int $playerId, string $gameDay): bool
    {
        return $this->db->execute(
            'UPDATE player_state SET returned_on = NULL WHERE player_id = ? AND returned_on = ?',
            [$playerId, $gameDay],
        ) === 1;
    }

    /**
     * The healing numbers from the balance file.
     */
    public function healing(): HealingRules
    {
        return $this->healing ??= HealingRules::fromBalance($this->balance);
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
        $next = GameClock::addDays($state->gameDay, 1);
        $this->db->execute(
            'UPDATE player_state SET game_day = ?, day_offset = day_offset + 1, ' . self::RESET . ', updated_at = ? WHERE player_id = ?',
            [$next, $state->maxHealth, Time::db($now), $next, $state->patrolsPerDay, Time::db($now), $playerId],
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

    /**
     * Set health. The healing clock starts again now, as with any change to health.
     */
    public function setHealth(int $playerId, int $health, \DateTimeInterface $now): PlayerState
    {
        return $this->change($playerId, $now, static function (PlayerState $state) use ($health): PlayerState {
            self::check($health, 0, $state->maxHealth, 'Health');

            return $state->with(health: $health);
        });
    }

    public function addSupplies(int $playerId, int $supplies, \DateTimeInterface $now): PlayerState
    {
        return $this->change($playerId, $now, static function (PlayerState $state) use ($supplies): PlayerState {
            self::check($supplies, 1, self::MAX_SUPPLIES - $state->supplies, 'Supplies');

            return $state->with(supplies: $state->supplies + $supplies);
        });
    }

    public function setStashed(int $playerId, int $stashed, \DateTimeInterface $now): PlayerState
    {
        return $this->change($playerId, $now, static function (PlayerState $state) use ($stashed): PlayerState {
            self::check($stashed, 0, self::MAX_SUPPLIES, 'Stashed supplies');

            return $state->with(stashed: $stashed);
        });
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

    /**
     * Set or clear the out-until-0400 lock. Health that came back before the lock is kept, and
     * none comes back while it holds.
     */
    public function setOutUntilReset(int $playerId, bool $out, \DateTimeInterface $now): PlayerState
    {
        return $this->change($playerId, $now, static fn (PlayerState $state): PlayerState => $state->with(outUntilReset: $out));
    }

    /**
     * Move the healing clock back, as if this many minutes had passed: natural healing shows
     * without the wait. It changes nothing while health is full, a fight is open or the player is
     * out until 0400, because no health comes back then.
     */
    public function letTimePass(int $playerId, int $minutes, \DateTimeInterface $now): PlayerState
    {
        $this->current($playerId, $now);
        self::check($minutes, 1, $this->healing()->naturalMinutesToFull, 'Minutes');

        return $this->update($playerId, 'health_at = health_at - INTERVAL ? MINUTE', [$minutes], $now);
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
     * Lock the player's day, change it and save it, in one transaction, so health that came back
     * on its own is stored first.
     *
     * @param \Closure(PlayerState): PlayerState $change Throws InvalidArgumentException to refuse.
     */
    private function change(int $playerId, \DateTimeInterface $now, \Closure $change): PlayerState
    {
        $this->db->transaction(function () use ($playerId, $now, $change): void {
            $this->save($change($this->lock($playerId, $now)), $now);
        });

        return $this->current($playerId, $now);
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
     * The player's row in their current game day: made on the first visit, and rolled over when
     * a daily reset has passed since the game last saw them.
     *
     * @return array<string, mixed>
     */
    private function freshRow(int $playerId, \DateTimeInterface $now, bool $forUpdate): array
    {
        $row = $this->row($playerId, $forUpdate);
        if ($row === null) {
            $this->db->execute(
                'INSERT INTO player_state (player_id, game_day, level, health, health_at, supplies, patrols_left, created_at, updated_at)'
                . ' VALUES (?, ?, 1, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE player_id = player_id',
                [
                    $playerId,
                    $this->clock->day($now),
                    $this->maxHealth(),
                    Time::db($now),
                    $this->balance->int('economy.starting_supplies'),
                    $this->patrolsPerDay(),
                    Time::db($now),
                    Time::db($now),
                ],
            );
            $row = $this->mustRow($playerId, $forUpdate);
        }

        $today = GameClock::addDays($this->clock->day($now), Row::int($row, 'day_offset'));
        if (GameClock::daysBetween(Row::string($row, 'game_day'), $today) > 0) {
            // Only rolls over a day that is still behind, so two pages opened at once reset it once.
            $this->db->execute(
                'UPDATE player_state SET game_day = ?, ' . self::RESET . ', updated_at = ? WHERE player_id = ? AND game_day < ?',
                [$today, $this->maxHealth(), Time::db($now), $today, $this->patrolsPerDay(), Time::db($now), $playerId, $today],
            );
            $row = $this->mustRow($playerId, $forUpdate);
        }

        return $row;
    }

    /**
     * True when the player's latest patrol is an open fight.
     */
    private function fightOpen(int $playerId, bool $forUpdate): bool
    {
        $status = $this->db->fetchValue(
            'SELECT status FROM patrols WHERE player_id = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$playerId],
        );

        return $status === PatrolStatus::Fight->value;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(int $playerId, bool $forUpdate = false): ?array
    {
        return $this->db->fetchOne(
            'SELECT ' . self::COLUMNS . ' FROM player_state WHERE player_id = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$playerId],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function mustRow(int $playerId, bool $forUpdate = false): array
    {
        return $this->row($playerId, $forUpdate) ?? throw new \RuntimeException(sprintf('No game state for player %d.', $playerId));
    }

    /**
     * The row as a state, with the health that natural healing has brought back since the healing
     * clock. Health, patrols and level are capped at the balance file's limits, so lowering a limit
     * never shows a player more than full before their next new day.
     *
     * @param array<string, mixed> $row
     */
    private function state(array $row, bool $fightOpen, \DateTimeInterface $now): PlayerState
    {
        $maxHealth = $this->maxHealth();
        $health = min(Row::int($row, 'health'), $maxHealth);
        $outUntilReset = Row::int($row, 'out_until_reset') === 1;

        $healingSince = null;
        if (!$fightOpen && !$outUntilReset && $health < $maxHealth) {
            $clock = Row::time($row, 'health_at');
            $healing = $this->healing();
            $gained = min($maxHealth - $health, $healing->naturalHealing($now->getTimestamp() - $clock->getTimestamp(), $maxHealth));
            $health += $gained;
            if ($health < $maxHealth) {
                $healingSince = Time::plus($clock, $healing->naturalSeconds($gained, $maxHealth));
            }
        }

        return new PlayerState(
            Row::int($row, 'player_id'),
            Row::string($row, 'game_day'),
            Row::int($row, 'day_offset'),
            min(Row::int($row, 'level'), $this->maxLevel()),
            $health,
            $maxHealth,
            Row::int($row, 'supplies'),
            min(Row::int($row, 'patrols_left'), $this->patrolsPerDay()),
            $this->patrolsPerDay(),
            $outUntilReset,
            Row::int($row, 'xp'),
            Row::int($row, 'stashed'),
            $healingSince,
        );
    }
}
