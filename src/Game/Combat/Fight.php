<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * One fight as it stands: the enemy, its numbers and health, the round, what the player has set up
 * for their next Attack, whether the player moves first, and the log so far.
 *
 * The enemy's numbers are copied in when the fight starts, so a balance change never changes a
 * fight that is already open. The player's health and supplies live in their game day, not here.
 * The fight is stored as JSON with its patrol, so a reload shows the same fight.
 *
 * The setup is stored as two flags, aimed and steady, so a release from before the steady shot can
 * still read a fight: it reads aimed and skips steady, and a steady shot it plays is a plain one.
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
    ) {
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
        if (!is_string($enemy) || $status === null || !is_bool($aimed) || !is_bool($steady) || !is_array($log) || !is_bool($firstMove)) {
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
