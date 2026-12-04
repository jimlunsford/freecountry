<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * One fight as it stands: the enemy, its numbers and health, the round, whether the player's
 * next Attack is aimed, and the log so far.
 *
 * The enemy's numbers are copied in when the fight starts, so a balance change never changes a
 * fight that is already open. The player's health and supplies live in their game day, not here.
 * The fight is stored as JSON with its patrol, so a reload shows the same fight.
 */
final class Fight
{
    /**
     * @param int $round Rounds played: 0 before the first move.
     * @param int $seed Drawn when the fight starts. It picks which line of each list the log shows.
     * @param list<LogEntry> $log Oldest first.
     */
    public function __construct(
        public readonly string $enemyId,
        public readonly EnemyStats $enemy,
        public readonly int $enemyHealth,
        public readonly int $round,
        public readonly bool $aimed,
        public readonly FightStatus $status,
        public readonly int $seed,
        public readonly array $log,
    ) {
    }

    public function isOpen(): bool
    {
        return $this->status === FightStatus::Open;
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
            'aimed' => $this->aimed,
            'status' => $this->status->value,
            'seed' => $this->seed,
            'log' => array_map(static fn (LogEntry $entry): array => $entry->toArray(), $this->log),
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
        $log = $data['log'] ?? null;
        if (!is_string($enemy) || $status === null || !is_bool($aimed) || !is_array($log)) {
            throw new \UnexpectedValueException('A stored fight is missing a field.');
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
            $aimed,
            $status,
            self::int($data, 'seed'),
            $entries,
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
