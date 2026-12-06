<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Support\Time;

/**
 * Each player's story, in player_story and player_story_events: read it, lock it, store it, and
 * note a story event found. The dev tools' changes are here too.
 *
 * An action that changes the story runs in one transaction. One that also changes the player's day
 * or patrol locks them first, the order every action locks in: the day (PlayerStates::lock()), then
 * the patrol (Patrols::lockLatest()), then the story. Invasion night touches only the story.
 */
final class Stories
{
    private const COLUMNS = 'player_id, serial, night_step, night_fight, night_done_at, briefings_had, bakalar_beaten, city_hall_beaten, story_next';

    public function __construct(
        private readonly Database $db,
        private readonly StoryRules $rules,
    ) {
    }

    public function rules(): StoryRules
    {
        return $this->rules;
    }

    /**
     * The player's story as it stands. A player with no row hasn't started invasion night.
     */
    public function current(int $playerId): PlayerStory
    {
        $row = $this->db->fetchOne('SELECT ' . self::COLUMNS . ' FROM player_story WHERE player_id = ?', [$playerId]);

        return $row === null ? PlayerStory::fresh($playerId) : self::fromRow($row, $this->found($playerId));
    }

    /**
     * Like current(), but the row stays locked until the transaction ends. Makes the row first when
     * there is none. Call it inside Database::transaction(), then save().
     */
    public function lock(int $playerId, \DateTimeInterface $now): PlayerStory
    {
        $this->db->execute(
            'INSERT INTO player_story (player_id, created_at, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE player_id = player_id',
            [$playerId, Time::db($now), Time::db($now)],
        );
        $row = $this->db->fetchOne('SELECT ' . self::COLUMNS . ' FROM player_story WHERE player_id = ? FOR UPDATE', [$playerId])
            ?? throw new \RuntimeException(sprintf('No story row for player %d.', $playerId));

        return self::fromRow($row, $this->found($playerId));
    }

    /**
     * Store the story. Only for a story from lock(), in the same transaction. The story events
     * found are stored as they are found, by found().
     */
    public function save(PlayerStory $story, \DateTimeInterface $now): void
    {
        $this->db->execute(
            'UPDATE player_story SET serial = ?, night_step = ?, night_fight = ?, night_done_at = IF(? = 1, COALESCE(night_done_at, ?), NULL),'
            . ' briefings_had = ?, bakalar_beaten = ?, city_hall_beaten = ?, story_next = ?, updated_at = ? WHERE player_id = ?',
            [
                $story->serial,
                $story->nightStep,
                $story->nightFight?->toJson(),
                $story->nightDone ? 1 : 0,
                Time::db($now),
                $story->briefingsHad,
                $story->bakalarBeaten ? 1 : 0,
                $story->cityHallBeaten ? 1 : 0,
                $story->next ? 1 : 0,
                Time::db($now),
                $story->playerId,
            ],
        );
    }

    /**
     * Note a story event as found, once. Only for a story from lock(), in the same transaction.
     * Returns the story with it, or the story as it was when it was already found.
     */
    public function find(PlayerStory $story, string $eventId, \DateTimeInterface $now): PlayerStory
    {
        if ($story->hasFound($eventId)) {
            return $story;
        }
        $this->db->execute(
            'INSERT INTO player_story_events (player_id, event_id, found_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE event_id = event_id',
            [$story->playerId, $eventId, Time::db($now)],
        );
        $story = $story->with(found: [...$story->found, $eventId]);
        $this->save($story, $now);

        return $story;
    }

    // The dev tools --------------------------------------------------------------------------

    /**
     * Play invasion night again from its first card. Nothing else changes: the briefings had and
     * the story events found stay.
     */
    public function replayNight(int $playerId, \DateTimeInterface $now): PlayerStory
    {
        return $this->change($playerId, $now, static fn (PlayerStory $story): PlayerStory => $story->with(nightStep: 0, nightFight: false, nightDone: false));
    }

    /**
     * Set the story step: invasion night done, $briefings briefings had and the first $sets sets
     * found, every event in them. No supply drop is paid.
     */
    public function setStep(int $playerId, int $briefings, int $sets, \DateTimeInterface $now): PlayerStory
    {
        $book = $this->rules->book();
        if ($briefings < 0 || $briefings > $this->rules->briefingCount()) {
            throw new \InvalidArgumentException(sprintf('Briefings had must be 0 to %d.', $this->rules->briefingCount()));
        }
        if ($sets < 0 || $sets > count($book->sets)) {
            throw new \InvalidArgumentException(sprintf('Sets found must be 0 to %d.', count($book->sets)));
        }

        return $this->change($playerId, $now, function (PlayerStory $story) use ($book, $briefings, $sets, $now): PlayerStory {
            $found = array_merge(...array_slice(array_values($book->sets), 0, $sets));
            $this->db->execute('DELETE FROM player_story_events WHERE player_id = ?', [$story->playerId]);
            foreach ($found as $eventId) {
                $this->db->execute(
                    'INSERT INTO player_story_events (player_id, event_id, found_at) VALUES (?, ?, ?)',
                    [$story->playerId, $eventId, Time::db($now)],
                );
            }

            return $story->with(nightDone: true, briefingsHad: $briefings, found: $found);
        });
    }

    /**
     * Make the player's next patrol a story event, when one is open, or stop it.
     */
    public function setNext(int $playerId, bool $next, \DateTimeInterface $now): PlayerStory
    {
        return $this->change($playerId, $now, static fn (PlayerStory $story): PlayerStory => $story->with(next: $next));
    }

    /**
     * Set the bosses beaten, with nothing paid: the dev tools' "set a boss beaten or not" goes
     * through BossRuns, which keeps the flags in step (City Hall beaten means Bakalar beaten).
     */
    public function setBeaten(int $playerId, bool $bakalar, bool $cityHall, \DateTimeInterface $now): PlayerStory
    {
        return $this->change($playerId, $now, static fn (PlayerStory $story): PlayerStory => $story->with(bakalarBeaten: $bakalar, cityHallBeaten: $cityHall));
    }

    /**
     * Forget the player's story: back to before invasion night, with no briefings and no story
     * events found.
     */
    public function reset(int $playerId): PlayerStory
    {
        $this->db->transaction(function () use ($playerId): void {
            $this->db->execute('DELETE FROM player_story_events WHERE player_id = ?', [$playerId]);
            $this->db->execute('DELETE FROM player_story WHERE player_id = ?', [$playerId]);
        });

        return $this->current($playerId);
    }

    /**
     * Lock the story, change it and save it, in one transaction.
     *
     * @param \Closure(PlayerStory): PlayerStory $change
     */
    private function change(int $playerId, \DateTimeInterface $now, \Closure $change): PlayerStory
    {
        $this->db->transaction(function () use ($playerId, $now, $change): void {
            $this->save($change($this->lock($playerId, $now)), $now);
        });

        return $this->current($playerId);
    }

    /**
     * The story events the player has found, in the order they found them.
     *
     * @return list<string>
     */
    private function found(int $playerId): array
    {
        $found = [];
        foreach ($this->db->fetchAll('SELECT event_id FROM player_story_events WHERE player_id = ? ORDER BY id', [$playerId]) as $row) {
            $found[] = Row::string($row, 'event_id');
        }

        return $found;
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $found
     */
    private static function fromRow(array $row, array $found): PlayerStory
    {
        $fight = Row::nullableString($row, 'night_fight');

        return new PlayerStory(
            Row::int($row, 'player_id'),
            Row::int($row, 'serial'),
            Row::int($row, 'night_step'),
            $fight === null ? null : Fight::fromJson($fight),
            Row::nullableString($row, 'night_done_at') !== null,
            Row::int($row, 'briefings_had'),
            Row::int($row, 'bakalar_beaten') === 1,
            Row::int($row, 'story_next') === 1,
            $found,
            Row::int($row, 'city_hall_beaten') === 1,
        );
    }
}
