<?php

declare(strict_types=1);

namespace FreeCountry\Game\Board;

use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Support\Logger;
use FreeCountry\Support\Time;

/**
 * Each player's board, in player_board and player_bounties: read it, lock it, count what an action
 * did toward the day's jobs, pay the jobs it finishes, and give the second wind a full board earns.
 * The dev tools' changes are here too.
 *
 * Counting happens inside the transaction of the action that earns it, after the action has locked
 * the player's day and patrol, the order every action locks in: the day, the patrol, then the board.
 * The action's form checks keep a double tap, a resent form or a second tab from playing twice, so
 * nothing counts or pays twice either.
 */
final class Boards
{
    private const COLUMNS = 'full_boards, second_winds, second_wind_on, dev_board, dev_board_on';

    public function __construct(
        private readonly Database $db,
        private readonly PlayerStates $states,
        private readonly BoardRules $rules,
        private readonly Logger $logger,
    ) {
    }

    public function rules(): BoardRules
    {
        return $this->rules;
    }

    /**
     * The player's board on a game day, as it stands.
     */
    public function current(int $playerId, string $gameDay): PlayerBoard
    {
        $row = $this->db->fetchOne('SELECT ' . self::COLUMNS . ' FROM player_board WHERE player_id = ?', [$playerId]);
        $rows = $this->db->fetchAll('SELECT job_id, progress, done_at FROM player_bounties WHERE player_id = ? AND game_day = ?', [$playerId, $gameDay]);

        return $this->board($playerId, $gameDay, $row, $rows);
    }

    /**
     * Like current(), but the rows stay locked until the transaction ends. Makes the player's row
     * first when there is none. Call it inside Database::transaction(), after locking the day.
     */
    public function lock(int $playerId, string $gameDay, \DateTimeInterface $now): PlayerBoard
    {
        $this->db->execute(
            'INSERT INTO player_board (player_id, created_at, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE player_id = player_id',
            [$playerId, Time::db($now), Time::db($now)],
        );
        $row = $this->db->fetchOne('SELECT ' . self::COLUMNS . ' FROM player_board WHERE player_id = ? FOR UPDATE', [$playerId])
            ?? throw new \RuntimeException(sprintf('No board row for player %d.', $playerId));
        $rows = $this->db->fetchAll('SELECT job_id, progress, done_at FROM player_bounties WHERE player_id = ? AND game_day = ? FOR UPDATE', [$playerId, $gameDay]);

        return $this->board($playerId, $gameDay, $row, $rows);
    }

    /**
     * Count what an action did toward the day's jobs, for the player's game day. A job that reaches
     * its count is done and pays, once, into carried supplies, and the day's last job makes a full
     * board, every tenth of which gives a second wind. Call it inside the action's transaction, with
     * the player's day from PlayerStates::lock(), then save the state it returns.
     *
     * @return array{PlayerState, BoardNews} The state with the pay in carried supplies, and what the
     *     action did on the board.
     */
    public function count(PlayerState $state, Tally $tally, \DateTimeInterface $now): array
    {
        $board = $this->lock($state->playerId, $state->gameDay, $now);
        $gains = [];
        foreach ($board->jobs as $job) {
            $gains[$job] = $this->rules->job($job)->gain($tally);
        }

        return $this->settle($state, $board, $gains, $now);
    }

    /**
     * A boss win gives a second wind, or the "holding two" news when the player holds the most.
     * BossRuns calls it inside the boss win's transaction, after locking the player's day, patrol,
     * run and story. The dev tools fire it on its own.
     */
    public function windFromBoss(int $playerId, string $gameDay, \DateTimeInterface $now): WindNews
    {
        $board = $this->lock($playerId, $gameDay, $now);
        [$board, $wind] = $this->giveWind($board, WindNews::FromBoss);
        $this->saveStanding($board, $now);
        $this->logger->info('Second wind from a boss', [
            'player_id' => $playerId,
            'second_wind' => $wind->value,
            'second_winds' => $board->secondWinds,
        ]);

        return $wind;
    }

    /**
     * Store the board's standing: full boards, second winds and the dev tools' board. Only for a
     * board from lock(), in the same transaction.
     */
    public function saveStanding(PlayerBoard $board, \DateTimeInterface $now): void
    {
        $this->db->execute(
            'UPDATE player_board SET full_boards = ?, second_winds = ?, second_wind_on = ?, dev_board = ?, dev_board_on = ?, updated_at = ? WHERE player_id = ?',
            [
                $board->fullBoards,
                $board->secondWinds,
                $board->secondWindOn,
                $board->devBoard ? implode(',', $board->jobs) : null,
                $board->devBoard ? $board->gameDay : null,
                Time::db($now),
                $board->playerId,
            ],
        );
    }

    // The dev tools --------------------------------------------------------------------------

    /**
     * Set the player's board for their game day by hand: $jobs, all different, as many as a board
     * holds. Their progress on the day's jobs starts again. At 0400 the day's own board comes back.
     *
     * @param list<string> $jobs
     */
    public function setBoard(int $playerId, array $jobs, \DateTimeImmutable $now): PlayerBoard
    {
        if (count($jobs) !== $this->rules->boardSize || count(array_unique($jobs)) !== count($jobs)) {
            throw new \InvalidArgumentException(sprintf('Pick %d different jobs.', $this->rules->boardSize));
        }
        foreach ($jobs as $job) {
            if (!$this->rules->isJob($job)) {
                throw new \InvalidArgumentException(sprintf('No job "%s".', $job));
            }
        }

        return $this->change($playerId, $now, function (PlayerState $state, PlayerBoard $board) use ($jobs, $now): PlayerState {
            $this->db->execute('DELETE FROM player_bounties WHERE player_id = ?', [$board->playerId]);
            $this->saveStanding($board->with(jobs: $jobs, devBoard: true, progress: [], done: []), $now);

            return $state;
        });
    }

    /**
     * Go back to the day's own board, with the progress on it started again.
     */
    public function clearBoard(int $playerId, \DateTimeImmutable $now): PlayerBoard
    {
        return $this->change($playerId, $now, function (PlayerState $state, PlayerBoard $board) use ($now): PlayerState {
            $this->db->execute('DELETE FROM player_bounties WHERE player_id = ?', [$board->playerId]);
            $this->saveStanding($board->with(jobs: $this->rules->board($board->gameDay), devBoard: false), $now);

            return $state;
        });
    }

    /**
     * Finish one of the day's jobs as if the player had played it: it pays, and it can make a full
     * board and give a second wind. Returns what it did.
     */
    public function finishJob(int $playerId, string $job, \DateTimeImmutable $now): BoardNews
    {
        return $this->db->transaction(function () use ($playerId, $job, $now): BoardNews {
            $state = $this->states->lock($playerId, $now);
            $board = $this->lock($playerId, $state->gameDay, $now);
            if (!in_array($job, $board->jobs, true)) {
                throw new \InvalidArgumentException(sprintf('"%s" is not on your board today.', $job));
            }
            if ($board->isDone($job)) {
                throw new \InvalidArgumentException('That job is done already.');
            }

            [$state, $news] = $this->settle($state, $board, [$job => $this->rules->count($job) - $board->progress($job)], $now);
            $this->states->save($state, $now);

            return $news;
        });
    }

    /**
     * Set how many full-board days the player has had.
     */
    public function setFullBoards(int $playerId, int $fullBoards, \DateTimeImmutable $now): PlayerBoard
    {
        if ($fullBoards < 0 || $fullBoards > 100000) {
            throw new \InvalidArgumentException('Full-board days must be 0 to 100000.');
        }

        return $this->change($playerId, $now, function (PlayerState $state, PlayerBoard $board) use ($fullBoards, $now): PlayerState {
            $this->saveStanding($board->with(fullBoards: $fullBoards), $now);

            return $state;
        });
    }

    /**
     * Give the player a second wind, as a full board or a boss win would: one more, or the "holding
     * two" news when they hold the most.
     */
    public function giveWindAs(int $playerId, WindNews $from, \DateTimeImmutable $now): WindNews
    {
        return $this->db->transaction(function () use ($playerId, $from, $now): WindNews {
            $state = $this->states->lock($playerId, $now);
            if ($from === WindNews::FromBoss) {
                return $this->windFromBoss($playerId, $state->gameDay, $now);
            }
            [$board, $wind] = $this->giveWind($this->lock($playerId, $state->gameDay, $now), WindNews::FromBoard);
            $this->saveStanding($board, $now);

            return $wind;
        });
    }

    /**
     * Forget that the player used a second wind today.
     */
    public function clearWindUsed(int $playerId, \DateTimeImmutable $now): PlayerBoard
    {
        return $this->change($playerId, $now, function (PlayerState $state, PlayerBoard $board) use ($now): PlayerState {
            $this->saveStanding($board->with(secondWindOn: null), $now);

            return $state;
        });
    }

    /**
     * Lock the day and the board, change them and save the day, in one transaction.
     *
     * @param \Closure(PlayerState, PlayerBoard): PlayerState $change
     */
    private function change(int $playerId, \DateTimeImmutable $now, \Closure $change): PlayerBoard
    {
        $gameDay = $this->db->transaction(function () use ($playerId, $now, $change): string {
            $state = $this->states->lock($playerId, $now);
            $this->states->save($change($state, $this->lock($playerId, $state->gameDay, $now)), $now);

            return $state->gameDay;
        });

        return $this->current($playerId, $gameDay);
    }

    /**
     * Add each job's gain to its progress, up to its count and never below 0. A job that reaches its
     * count is done and pays, and the day's last one makes a full board.
     *
     * @param array<string, int> $gains By job id.
     * @return array{PlayerState, BoardNews}
     */
    private function settle(PlayerState $state, PlayerBoard $board, array $gains, \DateTimeInterface $now): array
    {
        $progress = $board->progress;
        $done = $board->done;
        $changed = [];
        $finished = [];
        foreach ($board->jobs as $job) {
            if ($board->isDone($job)) {
                continue;
            }
            $count = $this->rules->count($job);
            $next = max(0, min($count, $board->progress($job) + ($gains[$job] ?? 0)));
            if ($next === $board->progress($job)) {
                continue;
            }
            $progress[$job] = $next;
            $changed[] = $job;
            if ($next >= $count) {
                $done[] = $job;
                $finished[] = $job;
            }
        }
        if ($changed === []) {
            return [$state, BoardNews::none()];
        }

        $after = $board->with(progress: $progress, done: $done);
        $wind = null;
        if ($finished !== [] && $after->isFull()) {
            [$after, $wind] = $this->fullBoard($after);
        }
        $this->saveDay($board, $after, $changed, $finished, $now);
        if ($after->fullBoards !== $board->fullBoards || $after->secondWinds !== $board->secondWinds) {
            $this->saveStanding($after, $now);
        }

        $pay = 0;
        foreach ($finished as $job) {
            $pay += $this->rules->pay($job);
            $this->logger->info('Board job done', [
                'player_id' => $state->playerId,
                'game_day' => $state->gameDay,
                'job' => $job,
                'pay' => $this->rules->pay($job),
            ]);
        }
        $pay = max(0, min($pay, PlayerStates::MAX_SUPPLIES - $state->supplies));
        if ($after->isFull() && !$board->isFull()) {
            $this->logger->info('Board full', [
                'player_id' => $state->playerId,
                'game_day' => $state->gameDay,
                'full_boards' => $after->fullBoards,
                'second_wind' => $wind->value ?? 'none',
                'second_winds' => $after->secondWinds,
            ]);
        }

        return [$state->with(supplies: $state->supplies + $pay), new BoardNews($finished, $pay, $wind)];
    }

    /**
     * A full-board day: count it, and every tenth gives a second wind.
     *
     * @return array{PlayerBoard, WindNews|null}
     */
    private function fullBoard(PlayerBoard $board): array
    {
        $board = $board->with(fullBoards: $board->fullBoards + 1);
        if (!$this->rules->earnsWind($board->fullBoards)) {
            return [$board, null];
        }

        return $this->giveWind($board, WindNews::FromBoard);
    }

    /**
     * One more second wind, unless the player holds the most.
     *
     * @return array{PlayerBoard, WindNews}
     */
    private function giveWind(PlayerBoard $board, WindNews $from): array
    {
        if ($board->secondWinds >= $this->rules->windsHeld) {
            return [$board, WindNews::HoldingTwo];
        }

        return [$board->with(secondWinds: $board->secondWinds + 1), $from];
    }

    /**
     * Store the day's progress on the jobs that changed. A day's first row removes the days before.
     *
     * @param list<string> $changed
     * @param list<string> $finished
     */
    private function saveDay(PlayerBoard $before, PlayerBoard $after, array $changed, array $finished, \DateTimeInterface $now): void
    {
        if ($before->progress === [] && $before->done === []) {
            $this->db->execute('DELETE FROM player_bounties WHERE player_id = ? AND game_day <> ?', [$after->playerId, $after->gameDay]);
        }
        foreach ($changed as $job) {
            $this->db->execute(
                'INSERT INTO player_bounties (player_id, game_day, job_id, progress, done_at) VALUES (?, ?, ?, ?, ?)'
                . ' ON DUPLICATE KEY UPDATE progress = VALUES(progress), done_at = VALUES(done_at)',
                [
                    $after->playerId,
                    $after->gameDay,
                    $job,
                    $after->progress($job),
                    in_array($job, $finished, true) ? Time::db($now) : null,
                ],
            );
        }
    }

    /**
     * @param array<string, mixed>|null $row The player's player_board row, or null.
     * @param list<array<string, mixed>> $rows The day's player_bounties rows.
     */
    private function board(int $playerId, string $gameDay, ?array $row, array $rows): PlayerBoard
    {
        $progress = [];
        $done = [];
        foreach ($rows as $job) {
            $id = Row::string($job, 'job_id');
            $progress[$id] = Row::int($job, 'progress');
            if (Row::nullableString($job, 'done_at') !== null) {
                $done[] = $id;
            }
        }
        if ($row === null) {
            return new PlayerBoard($playerId, $gameDay, $this->rules->board($gameDay), $progress, $done);
        }

        $devJobs = $this->devJobs($row, $gameDay);

        return new PlayerBoard(
            $playerId,
            $gameDay,
            $devJobs ?? $this->rules->board($gameDay),
            $progress,
            $done,
            Row::int($row, 'full_boards'),
            Row::int($row, 'second_winds'),
            Row::nullableString($row, 'second_wind_on'),
            $devJobs !== null,
        );
    }

    /**
     * The dev tools' board, when they set one for this game day and it still names a full board of
     * jobs.
     *
     * @param array<string, mixed> $row
     * @return list<string>|null
     */
    private function devJobs(array $row, string $gameDay): ?array
    {
        $jobs = Row::nullableString($row, 'dev_board');
        if ($jobs === null || Row::nullableString($row, 'dev_board_on') !== $gameDay) {
            return null;
        }
        $jobs = explode(',', $jobs);
        foreach ($jobs as $job) {
            if (!$this->rules->isJob($job)) {
                return null;
            }
        }

        return count($jobs) === $this->rules->boardSize && count(array_unique($jobs)) === count($jobs) ? $jobs : null;
    }
}
