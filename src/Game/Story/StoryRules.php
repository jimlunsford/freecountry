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
 *   briefing, or City Hall for the last set), every patrol is a story event until the set is found,
 *   with no roll for the event chance or the share (decision 59).
 * - The last briefing opens the first boss run, Bakalar, at its level. The run after it, City Hall,
 *   opens at city_hall_level once Bakalar is beaten and the last set is found: it waits for the set
 *   the way a briefing does. The town shows one boss button at a time, and a beaten boss is never
 *   fought again. Its win's order is the current order after Bakalar, and after City Hall, with
 *   Columbus freed, there is none.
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
        public readonly int $nightAttackPercent,
        public readonly int $nightHitPercent,
        public readonly int $nightCoverHitPercent,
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
        self::check($problems, 'story.night.attack_percent', $nightAttackPercent, 1, 99);
        self::check($problems, 'story.night.hit_percent', $nightHitPercent, 1, 90);
        self::check($problems, 'story.night.cover_hit_percent', $nightCoverHitPercent, 0, 90 - $nightHitPercent);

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
            $balance->int('story.night.attack_percent'),
            $balance->int('story.night.hit_percent'),
            $balance->int('story.night.cover_hit_percent'),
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
     * open, and the share otherwise. While a step waits, every patrol is one anyway: see chance().
     */
    public function share(PlayerStory $story): int
    {
        return $this->openEvents($story) === [] ? 0 : $this->sharePercent;
    }

    /**
     * What the next patrol can run into from the story. While a step waits for the open set, the
     * patrol is a story event for certain (decision 59).
     */
    public function chance(PlayerStory $story, int $level): StoryChance
    {
        $events = $this->openEvents($story);

        return new StoryChance(
            $events,
            $this->share($story),
            $story->next && $events !== [],
            $events !== [] && $this->waiting($story, $level),
        );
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
     * Once Bakalar is beaten, its win's order is the current order instead: see currentOrderFile().
     */
    public function currentOrder(PlayerStory $story): ?int
    {
        return $story->briefingsHad > 0 ? min($story->briefingsHad, count($this->briefings)) : null;
    }

    /**
     * The story file whose order is the current order: the last briefing had, then the first run's
     * win once Bakalar is beaten. Null before the first briefing, and once Columbus is freed: the
     * current order goes away.
     */
    public function currentOrderFile(PlayerStory $story): ?string
    {
        $first = $this->book->firstRun();

        return match (true) {
            $story->cityHallBeaten => null,
            $story->bakalarBeaten && $first !== null => $first->wonCards(),
            default => ($number = $this->currentOrder($story)) === null ? null : $this->briefingId($number),
        };
    }

    /**
     * True once the last briefing is had: it opens Bakalar (decision 47).
     */
    public function bakalarOpen(PlayerStory $story): bool
    {
        return $story->briefingsHad >= count($this->briefings);
    }

    /**
     * The level a run opens at: the last briefing's for the first run, Bakalar, and
     * city_hall_level for the runs after it. Its boss's numbers are set for a player at this level.
     */
    public function runLevel(BossRun $run): int
    {
        return $this->isFirstRun($run) && $this->briefings !== []
            ? $this->briefingLevel(count($this->briefings))
            : $this->cityHallLevel;
    }

    /**
     * True for the first run in config/story.php: Bakalar.
     */
    public function isFirstRun(BossRun $run): bool
    {
        return $this->book->firstRun()?->id === $run->id;
    }

    /**
     * True once the run's boss is beaten: Bakalar's flag for the first run, City Hall's for the
     * runs after it.
     */
    public function beaten(PlayerStory $story, BossRun $run): bool
    {
        return $this->isFirstRun($run) ? $story->bakalarBeaten : $story->cityHallBeaten;
    }

    /**
     * True once City Hall is beaten: Columbus is freed for this player (decision 56).
     */
    public function freed(PlayerStory $story): bool
    {
        return $story->cityHallBeaten;
    }

    /**
     * The run the town shows a button for: Bakalar once the last briefing is had, until it is
     * beaten, then City Hall until it is beaten. Null before the last briefing and once Columbus is
     * freed. One boss button at a time.
     */
    public function townRun(PlayerStory $story): ?BossRun
    {
        if (!$story->nightDone || !$this->bakalarOpen($story)) {
            return null;
        }
        foreach ($this->book->runs as $run) {
            if (!$this->beaten($story, $run)) {
                return $run;
            }
        }

        return null;
    }

    /**
     * What a run still waits on before it can start, in the order the town says it: nothing for
     * Bakalar once it is open; for City Hall, its level, the Bakalar win and the last set. Empty when
     * it can start. A beaten boss is never fought again: see beaten().
     *
     * @return list<RunWait>
     */
    public function runWaits(PlayerStory $story, int $level, BossRun $run): array
    {
        if ($this->isFirstRun($run)) {
            return $this->bakalarOpen($story) ? [] : [RunWait::Briefing];
        }

        $waits = [];
        if ($level < $this->runLevel($run)) {
            $waits[] = RunWait::Level;
        }
        if (!$story->bakalarBeaten) {
            $waits[] = RunWait::Bakalar;
        }
        if (!$this->isSetFound($story, count($this->book->sets))) {
            $waits[] = RunWait::Set;
        }

        return $waits;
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
