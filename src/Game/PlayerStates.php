<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\Inventories;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Support\Time;

/**
 * Each player's game day: patrols left, health, carried and stashed supplies, level, XP, and
 * whether they are out until 0400 after a loss. Stored in player_state, one row a player.
 *
 * The level comes from XP, through the XP table in config/balance.php. The level column holds the
 * level the player's full health was last grown for. Whenever the two differ, the first read after
 * brings the level in line, quietly: full health follows the level, and current health moves by the
 * same amount, never dropping a player who has health below 1. That is how players who had XP
 * before levels existed got their level, and how the dev tools' set XP works. A win that crosses a
 * mark levels up on the spot, in Patrols, with the banner.
 *
 * The daily reset needs no scheduled job. The first time the game sees a player in a new game
 * day, current() rolls their day over: patrols refill, health goes to full and the
 * out-until-0400 lock lifts. Supplies stay, carried and stashed. A player who skips days rolls
 * over once, straight to today. A fight or a boss run left open keeps the player's health as it
 * was: waiting for the reset never dodges a loss.
 *
 * Natural healing needs no scheduled job either. health_at, the healing clock, holds when health
 * last changed, and every read adds the health that has come back since, at the rate in
 * config/balance.php. Nothing is stored until the player's state is next saved, which keeps the
 * part of a point still on its way. Health doesn't come back while a fight or a boss run is open,
 * or while the player is out until 0400: the clock starts again from the next save.
 *
 * A player's numbers come from their level, their background and the gear they wear, which every
 * read takes from player_gear (Inventories). The first read gives a player without gear on their
 * starting gear: Dutch's weapon and armor for their level's tier.
 *
 * Patrols, boss runs, the aid station, the stash and gear change the day inside a transaction:
 * lock() reads the row and holds it, save() writes it back. lock() locks the player's game day,
 * then their patrol, then their boss run, then their gear, the order every action locks them in.
 * The methods below save() are the dev tools. Each one starts by rolling the day over, if one is
 * due, so a tool never works on yesterday's state.
 */
final class PlayerStates
{
    private const COLUMNS = 'player_id, game_day, day_offset, level, xp, fights_won, health, health_at, supplies, stashed, patrols_left,'
        . ' out_until_reset, drop_next_win, captured_on';

    /**
     * Health at the reset: full, unless a fight or a boss run is open. The reset UPDATEs pass full
     * health where the "?" is.
     */
    private const RESET_HEALTH = 'IF(EXISTS (SELECT 1 FROM patrols WHERE patrols.player_id = player_state.player_id'
        . " AND patrols.status = 'fight') OR EXISTS (SELECT 1 FROM player_runs WHERE player_runs.player_id = player_state.player_id"
        . " AND player_runs.status = 'open'), health, ?)";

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

    /** The most XP a row can hold: the limit of the INT UNSIGNED column. */
    public const MAX_XP = 4294967295;

    /** The most wins a row can count: the limit of the INT UNSIGNED column. */
    public const MAX_FIGHTS_WON = 4294967295;

    private ?HealingRules $healing = null;

    private ?PlayerRules $rules = null;

    private ?Inventories $inventories = null;

    /** @var array<int, Background|null> Each player's background, once read. It never changes. */
    private array $backgrounds = [];

    public function __construct(
        private readonly Database $db,
        private readonly GameClock $clock,
        private readonly Balance $balance,
        private readonly Catalog $catalog,
    ) {
    }

    /**
     * The player's state in their current game day, health as it stands now. Makes it on the
     * first visit and rolls it over when a daily reset has passed since the game last saw them.
     */
    public function current(int $playerId, \DateTimeInterface $now): PlayerState
    {
        $row = $this->freshRow($playerId, $now, false);

        return $this->state($row, $this->fightOpen($playerId, false), $this->run($playerId, false), $now);
    }

    /**
     * Like current(), but the row stays locked until the transaction ends, so nothing else can
     * change the player's day in between. The player's patrol row, boss run and gear are locked too,
     * after it, the order every action locks them in. Call it inside Database::transaction(), then
     * save().
     */
    public function lock(int $playerId, \DateTimeInterface $now): PlayerState
    {
        // A plain read first makes the row and the starting gear, so the locking reads find them.
        $row = $this->freshRow($playerId, $now, false);
        $this->inventories()->of($playerId, $this->level($row), $now);
        $row = $this->freshRow($playerId, $now, true);
        $fightOpen = $this->fightOpen($playerId, true);

        return $this->state($row, $fightOpen, $this->run($playerId, true), $now, true);
    }

    /**
     * Store health, supplies carried and stashed, patrols left, the lock, XP, level, fights won, the
     * next-win drop and the day the captured piece was last bought. Only for a state from lock(), in
     * the same transaction. Health from natural healing is stored too, and the healing clock moves
     * on with it.
     */
    public function save(PlayerState $state, \DateTimeInterface $now): void
    {
        $this->db->execute(
            'UPDATE player_state SET health = ?, health_at = ?, supplies = ?, stashed = ?, patrols_left = ?, out_until_reset = ?,'
            . ' xp = ?, level = ?, fights_won = ?, drop_next_win = ?, captured_on = ?, updated_at = ? WHERE player_id = ? AND game_day = ?',
            [
                $state->health,
                Time::db($state->healingSince ?? $now),
                $state->supplies,
                $state->stashed,
                $state->patrolsLeft,
                $state->outUntilReset ? 1 : 0,
                $state->xp,
                $state->level,
                $state->fightsWon,
                $state->dropNextWin ? 1 : 0,
                $state->capturedOn,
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

    /**
     * The player numbers from the balance file: levels and the backgrounds.
     */
    public function rules(): PlayerRules
    {
        return $this->rules ??= PlayerRules::fromBalance($this->balance);
    }

    /**
     * What players own, and the starting gear.
     */
    public function inventories(): Inventories
    {
        return $this->inventories ??= new Inventories($this->db, Armory::fromBalance($this->balance, $this->catalog));
    }

    /**
     * Every gear item with its numbers.
     */
    public function armory(): Armory
    {
        return $this->inventories()->armory();
    }

    /**
     * The background the player picked at sign-up, or null if their account is gone.
     */
    public function background(int $playerId): ?Background
    {
        if (!array_key_exists($playerId, $this->backgrounds)) {
            $value = $this->db->fetchValue('SELECT background FROM players WHERE id = ?', [$playerId]);
            $this->backgrounds[$playerId] = is_string($value) ? Background::tryFrom($value) : null;
        }

        return $this->backgrounds[$playerId];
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
     * Set the level: XP goes to the level's mark, and the level's growth comes with it. Full
     * health follows the level, and current health moves by the same amount. No banner.
     */
    public function setLevel(int $playerId, int $level, \DateTimeInterface $now): PlayerState
    {
        self::check($level, 1, $this->maxLevel(), 'Level');

        return $this->setXp($playerId, $this->rules()->levels()->mark($level), $now);
    }

    /**
     * Set XP, to land just under a mark. The level follows the XP, with its growth, as with
     * setLevel(). No banner.
     */
    public function setXp(int $playerId, int $xp, \DateTimeInterface $now): PlayerState
    {
        $this->current($playerId, $now);
        self::check($xp, 0, self::MAX_XP, 'XP');

        return $this->update($playerId, 'xp = ?', [$xp], $now);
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
     * Make the player's next win drop gear, or stop it. The win clears it.
     */
    public function setDropNextWin(int $playerId, bool $drop, \DateTimeInterface $now): PlayerState
    {
        return $this->change($playerId, $now, static fn (PlayerState $state): PlayerState => $state->with(dropNextWin: $drop));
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
        return $this->rules()->levels()->maxLevel;
    }

    /**
     * The player's numbers at a level, wearing $loadout.
     */
    public function stats(int $playerId, int $level, Loadout $loadout): PlayerStats
    {
        return $this->rules()->stats($level, $this->background($playerId), $loadout);
    }

    /**
     * The player's full health at a level. Gear never changes it.
     */
    public function maxHealth(int $playerId, int $level): int
    {
        return $this->rules()->maxHealth($level, $this->background($playerId));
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
     * The player's row in their current game day: made on the first visit, its level brought in
     * line with its XP, and rolled over when a daily reset has passed since the game last saw them.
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
                    $this->maxHealth($playerId, 1),
                    Time::db($now),
                    $this->balance->int('economy.starting_supplies'),
                    $this->patrolsPerDay(),
                    Time::db($now),
                    Time::db($now),
                ],
            );
            $row = $this->mustRow($playerId, $forUpdate);
        }

        $stored = $this->level($row);
        $earned = $this->rules()->levels()->level(Row::int($row, 'xp'));
        if ($stored !== $earned) {
            // Only moves a level that is still the one read, so two pages opened at once grow it once.
            $grown = $this->maxHealth($playerId, $earned) - $this->maxHealth($playerId, $stored);
            $this->db->execute(
                'UPDATE player_state SET level = ?, health = LEAST(?, GREATEST(LEAST(health, 1), CAST(health AS SIGNED) + ?)),'
                . ' updated_at = ? WHERE player_id = ? AND level = ?',
                [$earned, $this->maxHealth($playerId, $earned), $grown, Time::db($now), $playerId, Row::int($row, 'level')],
            );
            $row = $this->mustRow($playerId, $forUpdate);
        }

        $today = GameClock::addDays($this->clock->day($now), Row::int($row, 'day_offset'));
        if (GameClock::daysBetween(Row::string($row, 'game_day'), $today) > 0) {
            // Only rolls over a day that is still behind, so two pages opened at once reset it once.
            $this->db->execute(
                'UPDATE player_state SET game_day = ?, ' . self::RESET . ', updated_at = ? WHERE player_id = ? AND game_day < ?',
                [
                    $today,
                    $this->maxHealth($playerId, $this->level($row)),
                    Time::db($now),
                    $today,
                    $this->patrolsPerDay(),
                    Time::db($now),
                    $playerId,
                    $today,
                ],
            );
            $row = $this->mustRow($playerId, $forUpdate);
        }

        return $row;
    }

    /**
     * The row's level, kept to 1 to the top level, so lowering the cap never shows a player more.
     *
     * @param array<string, mixed> $row
     */
    private function level(array $row): int
    {
        return max(1, min(Row::int($row, 'level'), $this->maxLevel()));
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
     * Where the player's boss run stands: open, and whether a win's boss gear waits for room in the
     * pack. Reads and locks the run row when asked, after the patrol row, the order every action
     * locks them in.
     *
     * @return array{open: bool, gearWaiting: bool}
     */
    private function run(int $playerId, bool $forUpdate): array
    {
        $row = $this->db->fetchOne(
            'SELECT status, gear_status FROM player_runs WHERE player_id = ?' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$playerId],
        );

        return [
            'open' => $row !== null && Row::string($row, 'status') === 'open',
            'gearWaiting' => $row !== null && Row::nullableString($row, 'gear_status') === 'waiting',
        ];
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
     * clock, and the player's gear. Health, patrols and level are capped at the balance file's
     * limits, so lowering a limit never shows a player more than full before their next new day.
     *
     * @param array<string, mixed> $row
     * @param array{open: bool, gearWaiting: bool} $run Where the player's boss run stands.
     * @param bool $forUpdate Lock the player's gear too.
     */
    private function state(array $row, bool $fightOpen, array $run, \DateTimeInterface $now, bool $forUpdate = false): PlayerState
    {
        $runOpen = $run['open'];
        $playerId = Row::int($row, 'player_id');
        $inventory = $this->inventories()->of($playerId, $this->level($row), $now, $forUpdate);
        $stats = $this->stats($playerId, $this->level($row), $inventory->loadout());
        $maxHealth = $stats->maxHealth;
        $health = min(Row::int($row, 'health'), $maxHealth);
        $outUntilReset = Row::int($row, 'out_until_reset') === 1;

        $healingSince = null;
        if (!$fightOpen && !$runOpen && !$outUntilReset && $health < $maxHealth) {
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
            $stats,
            $health,
            Row::int($row, 'supplies'),
            min(Row::int($row, 'patrols_left'), $this->patrolsPerDay()),
            $this->patrolsPerDay(),
            $outUntilReset,
            Row::int($row, 'xp'),
            Row::int($row, 'stashed'),
            $healingSince,
            $inventory,
            Row::int($row, 'fights_won'),
            Row::int($row, 'drop_next_win') === 1,
            Row::nullableString($row, 'captured_on'),
            $runOpen,
            $run['gearWaiting'],
        );
    }
}
