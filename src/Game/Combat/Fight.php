<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * One fight as it stands: the enemy, its numbers and health, the round, what the player has set up
 * for their next Attack, whether the player moves first, and the log so far. A fight of a boss run
 * also says that Fall back is off, and a boss fight carries its signature move (BossTurns). A
 * patrol fight after City Hall says it is a holdout.
 *
 * The enemy's numbers are copied in when the fight starts, so a balance change never changes a
 * fight that is already open. The player's health and supplies live in their game day, not here.
 * The fight is stored as JSON with its patrol, or with the player's run, so a reload shows the same
 * fight.
 *
 * The setup is stored as two flags, aimed and steady, so a release from before the steady shot can
 * still read a fight: it reads aimed and skips steady, and a steady shot it plays is a plain one.
 * The keys added since (no_fall_back, holdout and boss) are left out when they say nothing new, and
 * a release that doesn't know them skips them: a holdout it reads is a fight like any other, with
 * the holdout's numbers.
 */
final class Fight
{
    /**
     * @param int $round Rounds played: 0 before the first move.
     * @param int $seed Drawn when the fight starts. It picks which line of each list the log shows.
     * @param Setup $setup What the player's last move set up for their next Attack.
     * @param list<LogEntry> $log Oldest first, starting with the contact line.
     * @param bool $firstMove True when the player moves first: the enemy doesn't act in round one.
     *     The cop's bonus, rolled when the fight starts and kept with it, so a reload never
     *     rolls again.
     * @param bool $noFallBack True in a boss run's fights: Fall back is off (decision 49).
     * @param bool $holdout True for a holdout after City Hall (decisions 63 and 65): the enemy came at
     *     the holdouts' share of its numbers, and a win pays their share.
     * @param BossTurns|null $boss A boss's signature move and where it stands. Null for every
     *     other fight.
     */
    public function __construct(
        public readonly string $enemyId,
        public readonly EnemyStats $enemy,
        public readonly int $enemyHealth,
        public readonly int $round,
        public readonly Setup $setup,
        public readonly FightStatus $status,
        public readonly int $seed,
        public readonly array $log,
        public readonly bool $firstMove = false,
        public readonly bool $noFallBack = false,
        public readonly bool $holdout = false,
        public readonly ?BossTurns $boss = null,
    ) {
    }

    /**
     * The same fight with its boss's turns changed: the dev tools' "next boss turn is the
     * signature move".
     */
    public function withBoss(?BossTurns $boss): self
    {
        return new self(
            $this->enemyId,
            $this->enemy,
            $this->enemyHealth,
            $this->round,
            $this->setup,
            $this->status,
            $this->seed,
            $this->log,
            $this->firstMove,
            $this->noFallBack,
            $this->holdout,
            $boss,
        );
    }

    /**
     * True when the boss warned on its last turn: its strike comes on its next.
     */
    public function warned(): bool
    {
        return $this->isOpen() && ($this->boss->warned ?? false);
    }

    /**
     * The rounds the boss's guard still fires, 0 when it isn't in the fight.
     */
    public function guardLeft(): int
    {
        return $this->isOpen() ? ($this->boss->guardLeft ?? 0) : 0;
    }

    /**
     * True when the player's next Attack is an aimed shot.
     */
    public function aimed(): bool
    {
        return $this->setup === Setup::Aimed;
    }

    /**
     * True when the player's next Attack is a steady shot, after taking cover.
     */
    public function steady(): bool
    {
        return $this->setup === Setup::Steady;
    }

    public function isOpen(): bool
    {
        return $this->status === FightStatus::Open;
    }

    /**
     * The log as the player reads it, oldest first: the stored log, with the cop's line right after
     * the contact line when the player moved first. The cop's line is never stored, only the first
     * move, so a release that doesn't know the line can still read the fight.
     *
     * @return list<LogEntry>
     */
    public function shownLog(): array
    {
        if (!$this->firstMove || $this->log === []) {
            return $this->log;
        }

        [$contact] = $this->log;

        return [$contact, new LogEntry(LogLine::CopFirst, 0, $contact->at, $contact->hp), ...array_slice($this->log, 1)];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'enemy' => $this->enemyId,
            'stats' => $this->enemy->toArray(),
            'enemy_health' => $this->enemyHealth,
            'round' => $this->round,
            'aimed' => $this->aimed(),
            'steady' => $this->steady(),
            'status' => $this->status->value,
            'seed' => $this->seed,
            'log' => array_map(static fn (LogEntry $entry): array => $entry->toArray(), $this->log),
            'first_move' => $this->firstMove,
            ...($this->noFallBack ? ['no_fall_back' => true] : []),
            ...($this->holdout ? ['holdout' => true] : []),
            ...($this->boss === null ? [] : ['boss' => $this->boss->toArray()]),
        ];
    }

    public function toJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public static function fromJson(string $json): self
    {
        $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new \UnexpectedValueException('A stored fight is not an object.');
        }

        $stats = is_array($data['stats'] ?? null) ? $data['stats'] : [];
        $status = is_string($data['status'] ?? null) ? FightStatus::tryFrom($data['status']) : null;
        $enemy = $data['enemy'] ?? null;
        $aimed = $data['aimed'] ?? null;
        // A fight stored before the steady shot existed has no steady: the player isn't steady.
        $steady = $data['steady'] ?? false;
        $log = $data['log'] ?? null;
        // A fight stored before the cop's first move existed has no first_move: nobody moved first.
        $firstMove = $data['first_move'] ?? false;
        // Left out when false, and in every fight stored before the boss runs.
        $noFallBack = $data['no_fall_back'] ?? false;
        $holdout = $data['holdout'] ?? false;
        $boss = $data['boss'] ?? null;
        if (!is_string($enemy) || $status === null || !is_bool($aimed) || !is_bool($steady) || !is_array($log) || !is_bool($firstMove)
            || !is_bool($noFallBack) || !is_bool($holdout) || ($boss !== null && !is_array($boss))) {
            throw new \UnexpectedValueException('A stored fight is missing a field.');
        }
        if ($aimed && $steady) {
            throw new \UnexpectedValueException('A stored fight is both aimed and steady.');
        }

        $entries = [];
        foreach ($log as $entry) {
            if (!is_array($entry)) {
                throw new \UnexpectedValueException('A stored log entry is not an object.');
            }
            $entries[] = LogEntry::fromArray($entry);
        }

        return new self(
            $enemy,
            new EnemyStats(
                self::int($stats, 'health'),
                self::int($stats, 'attack'),
                self::int($stats, 'defense'),
                self::int($stats, 'xp'),
                self::int($stats, 'supplies'),
            ),
            self::int($data, 'enemy_health'),
            self::int($data, 'round'),
            match (true) {
                $aimed => Setup::Aimed,
                $steady => Setup::Steady,
                default => Setup::None,
            },
            $status,
            self::int($data, 'seed'),
            $entries,
            $firstMove,
            $noFallBack,
            $holdout,
            $boss === null ? null : BossTurns::fromArray($boss),
        );
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function int(array $data, string $key): int
    {
        $value = $data[$key] ?? null;
        if (!is_int($value)) {
            throw new \UnexpectedValueException(sprintf('A stored fight has no whole number "%s".', $key));
        }

        return $value;
    }
}
