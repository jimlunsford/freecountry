<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * One line of a fight's log: which content line list, the round, when it happened, the numbers
 * that fill its placeholders, and the player's health after it.
 *
 * The words aren't stored, only the line list. The screen picks the line and fills it in when
 * it shows the log, so a reload shows the same log and content fixes show up at once.
 */
final class LogEntry
{
    /**
     * @param int $round 0 for the contact line, before the first move.
     * @param int $at When it happened, as a Unix time.
     * @param int $hp The player's health after this line.
     */
    public function __construct(
        public readonly LogLine $line,
        public readonly int $round,
        public readonly int $at,
        public readonly int $hp,
        public readonly ?int $dmg = null,
        public readonly ?int $heal = null,
        public readonly ?int $cost = null,
    ) {
    }

    /**
     * The numbers for the line's placeholders, without {enemy}.
     *
     * @return array<string, int>
     */
    public function values(): array
    {
        $values = ['hp' => $this->hp];
        foreach (['dmg' => $this->dmg, 'heal' => $this->heal, 'cost' => $this->cost] as $name => $value) {
            if ($value !== null) {
                $values[$name] = $value;
            }
        }

        return $values;
    }

    /**
     * @return array{line: string, round: int, at: int, hp: int, dmg?: int, heal?: int, cost?: int}
     */
    public function toArray(): array
    {
        $data = ['line' => $this->line->value, 'round' => $this->round, 'at' => $this->at, 'hp' => $this->hp];
        foreach (['dmg' => $this->dmg, 'heal' => $this->heal, 'cost' => $this->cost] as $name => $value) {
            if ($value !== null) {
                $data[$name] = $value;
            }
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $line = is_string($data['line'] ?? null) ? LogLine::tryFrom($data['line']) : null;
        if ($line === null) {
            throw new \UnexpectedValueException('A stored log entry has no known line.');
        }

        return new self(
            $line,
            self::int($data, 'round'),
            self::int($data, 'at'),
            self::int($data, 'hp'),
            self::nullableInt($data, 'dmg'),
            self::nullableInt($data, 'heal'),
            self::nullableInt($data, 'cost'),
        );
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function int(array $data, string $key): int
    {
        $value = $data[$key] ?? null;
        if (!is_int($value)) {
            throw new \UnexpectedValueException(sprintf('A stored log entry has no whole number "%s".', $key));
        }

        return $value;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    private static function nullableInt(array $data, string $key): ?int
    {
        return array_key_exists($key, $data) ? self::int($data, $key) : null;
    }
}
