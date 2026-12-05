<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\PatrolEvent;
use FreeCountry\Support\SettingsException;

/**
 * The story path's rules: config/story.php's ids with the story numbers from config/balance.php.
 * Everything here follows from a player's story and level, so the game and the career simulator
 * work it out the same way and nothing is stored twice.
 *
 * The path runs in order, each step waiting for the one before (decisions 47 and 54):
 *
 * - Set 1 opens once invasion night is done. Each later set but the last opens once the briefing
 *   before it is had, and the last set once Bakalar is beaten. A set stays open until all its events
 *   are found, and the next set never opens before that.
 * - Briefing k is due once the player has its level and set k is found, and every briefing before
 *   it is had. They come one at a time, in order.
 * - While the open set has events the player hasn't found, a patrol's event is a story event from it
 *   share_percent of the time. Once the player has the level the next step waits on (the set's
 *   briefing, or City Hall for the last set), the share rises to waiting_share_percent until the set
 *   is found.
 */
final class StoryRules
{
    /**
     * @param list<array{id: string, level: int, drop: int}> $briefings In order.
     */
    public function __construct(
        private readonly StoryBook $book,
        private readonly array $briefings,
        public readonly int $cityHallLevel,
        public readonly int $sharePercent,
        public readonly int $waitingSharePercent,
        public readonly int $nightAttackPercent,
        public readonly int $nightHitPercent,
        public readonly int $nightCoverHitPercent,
        public readonly int $simulatedBakalarDays,
    ) {
        $problems = [];
        if (array_column($briefings, 'id') !== $book->briefings) {
            $problems[] = sprintf('story.briefings must give a level and a drop to each briefing in config/story.php, in its order: %s.', implode(', ', $book->briefings));
        }
        $level = 1;
        foreach ($briefings as $briefing) {
            if ($briefing['level'] <= $level) {
                $problems[] = sprintf('story.briefings.%s.level must be above %d: each briefing comes at a higher level than the one before, and never at level 1.', $briefing['id'], $level);
            }
            $level = max($level, $briefing['level']);
            self::check($problems, sprintf('story.briefings.%s.drop', $briefing['id']), $briefing['drop'], 0, 100000);
        }
        if ($cityHallLevel <= $level) {
            $problems[] = sprintf('story.city_hall_level must be above the last briefing\'s level, %d.', $level);
        }
        self::check($problems, 'story.share_percent', $sharePercent, 1, 100);
        self::check($problems, 'story.waiting_share_percent', $waitingSharePercent, $sharePercent, 100);
        self::check($problems, 'story.night.attack_percent', $nightAttackPercent, 1, 99);
        self::check($problems, 'story.night.hit_percent', $nightHitPercent, 1, 90);
        self::check($problems, 'story.night.cover_hit_percent', $nightCoverHitPercent, 0, 90 - $nightHitPercent);
        self::check($problems, 'story.simulated_bakalar_days', $simulatedBakalarDays, 0, 365);

        if ($problems !== []) {
            throw new SettingsException("The story numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance, StoryBook $book): self
    {
        $briefings = [];
        foreach (array_keys($balance->array('story.briefings')) as $id) {
            $id = (string) $id;
            $briefings[] = [
                'id' => $id,
                'level' => $balance->int('story.briefings.' . $id . '.level'),
                'drop' => $balance->int('story.briefings.' . $id . '.drop'),
            ];
        }

        return new self(
            $book,
            $briefings,
            $balance->int('story.city_hall_level'),
            $balance->int('story.share_percent'),
            $balance->int('story.waiting_share_percent'),
            $balance->int('story.night.attack_percent'),
            $balance->int('story.night.hit_percent'),
            $balance->int('story.night.cover_hit_percent'),
            $balance->int('story.simulated_bakalar_days'),
        );
    }

    public function book(): StoryBook
    {
        return $this->book;
    }

    /**
     * How many briefings there are.
     */
    public function briefingCount(): int
    {
        return count($this->briefings);
    }

    /**
     * The briefing's story file id, counting from 1.
     */
    public function briefingId(int $number): string
    {
        return $this->briefing($number)['id'];
    }

    /**
     * The level briefing $number calls the player in at, counting from 1.
     */
    public function briefingLevel(int $number): int
    {
        return $this->briefing($number)['level'];
    }

    /**
     * The supply drop briefing $number pays when it opens, counting from 1.
     */
    public function drop(int $number): int
    {
        return $this->briefing($number)['drop'];
    }

    /**
     * The set that is open now, counting from 1, or null: none is open yet, or every set is found.
     */
    public function openSet(PlayerStory $story): ?int
    {
        $number = 0;
        foreach ($this->book->sets as $events) {
            $number++;
            if ($this->setFound($story, $events)) {
                continue;
            }

            return $this->unlocked($story, $number) ? $number : null;
        }

        return null;
    }

    /**
     * True once every event of set $number is found, counting from 1.
     */
    public function isSetFound(PlayerStory $story, int $number): bool
    {
        $events = array_values($this->book->sets)[$number - 1] ?? null;

        return $events !== null && $this->setFound($story, $events);
    }

    /**
     * How many sets the player has found, from the first, in order.
     */
    public function setsFound(PlayerStory $story): int
    {
        $found = 0;
        foreach ($this->book->sets as $events) {
            if (!$this->setFound($story, $events)) {
                break;
            }
            $found++;
        }

        return $found;
    }

    /**
     * The open set's events the player hasn't found, in config/story.php's order.
     *
     * @return list<PatrolEvent>
     */
    public function openEvents(PlayerStory $story): array
    {
        $set = $this->openSet($story);
        if ($set === null) {
            return [];
        }

        $events = [];
        foreach (array_values($this->book->sets)[$set - 1] ?? [] as $id) {
            $event = $this->book->event($id);
            if ($event !== null && !$story->hasFound($id)) {
                $events[] = $event;
            }
        }

        return $events;
    }

    /**
     * The level the step after set $number waits on: its briefing's, or City Hall's for the last set.
     */
    public function gateLevel(int $number): int
    {
        return $number <= count($this->briefings) ? $this->briefingLevel($number) : $this->cityHallLevel;
    }

    /**
     * True when the player has the level the next step waits on, but not the open set: a briefing,
     * or City Hall, waits for it.
     */
    public function waiting(PlayerStory $story, int $level): bool
    {
        $set = $this->openSet($story);

        return $set !== null && $level >= $this->gateLevel($set);
    }

    /**
     * The chance, in percent, that a patrol's event is a story event now: 0 with no story event
     * open, the raised share while a step waits, and the usual share otherwise.
     */
    public function share(PlayerStory $story, int $level): int
    {
        return match (true) {
            $this->openEvents($story) === [] => 0,
            $this->waiting($story, $level) => $this->waitingSharePercent,
            default => $this->sharePercent,
        };
    }

    /**
     * What the next patrol can run into from the story.
     */
    public function chance(PlayerStory $story, int $level): StoryChance
    {
        $events = $this->openEvents($story);

        return new StoryChance($events, $this->share($story, $level), $story->next && $events !== []);
    }

    /**
     * The briefing that is due now, counting from 1, or null. Only the next one in order can be due,
     * once the player has its level and its set.
     */
    public function dueBriefing(PlayerStory $story, int $level): ?int
    {
        $next = $story->briefingsHad + 1;
        if (!$story->nightDone || $next > count($this->briefings)) {
            return null;
        }

        return $level >= $this->briefingLevel($next) && $this->isSetFound($story, $next) ? $next : null;
    }

    /**
     * The briefing whose order is the current order, counting from 1, or null before the first.
     */
    public function currentOrder(PlayerStory $story): ?int
    {
        return $story->briefingsHad > 0 ? min($story->briefingsHad, count($this->briefings)) : null;
    }

    /**
     * True once the last briefing is had: it opens Bakalar (decision 47).
     */
    public function bakalarOpen(PlayerStory $story): bool
    {
        return $story->briefingsHad >= count($this->briefings);
    }

    /**
     * True once set $number is open or found: the step before it is done.
     */
    public function unlocked(PlayerStory $story, int $number): bool
    {
        return match (true) {
            $number <= 1 => $story->nightDone,
            $number <= count($this->briefings) => $story->briefingsHad >= $number - 1,
            default => $story->bakalarBeaten && $story->briefingsHad >= count($this->briefings),
        };
    }

    /**
     * @param list<string> $events
     */
    private function setFound(PlayerStory $story, array $events): bool
    {
        foreach ($events as $id) {
            if (!$story->hasFound($id)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{id: string, level: int, drop: int}
     */
    private function briefing(int $number): array
    {
        return $this->briefings[$number - 1] ?? throw new \InvalidArgumentException(sprintf('There is no briefing %d.', $number));
    }

    /**
     * @param list<string> $problems
     */
    private static function check(array &$problems, string $key, int $value, int $min, int $max): void
    {
        if ($value < $min || $value > $max) {
            $problems[] = sprintf('%s is %d. It must be %d to %d.', $key, $value, $min, $max);
        }
    }
}
