<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Board\Job;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\SignatureMove;
use FreeCountry\Game\Enemy;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\PatrolEvent;

/**
 * The story path's logic, by id, from config/story.php: the story events and their sets,
 * invasion night, the briefings, the boss runs and the boss gear, the closing card, the jobs on the
 * safehouse board and the second wind's file. The rules for the file are in its header. No
 * story text: the words live in the content folder under the same ids.
 *
 * Catalog loads it with the other logic files, and every problem is reported at once.
 */
final class StoryBook
{
    public const FILE = 'story.php';

    /** The boss gear's names and cards are in gear/boss-gear.json. */
    public const BOSS_GEAR_FILE = 'boss-gear';

    private const KEYS = ['events', 'sets', 'invasion_night', 'briefings', 'runs', 'boss_gear', 'closing', 'bounties', 'second_wind'];

    private const NIGHT_KEYS = ['cards', 'fight_after', 'enemy', 'lines', 'steps'];

    private const RUN_KEYS = ['guards', 'boss', 'fights_after', 'signature', 'gear'];

    /** A run meets two guards before its boss (decision 49). */
    private const GUARDS = BossRun::FIGHTS - 1;

    /** Line list names: lowercase words joined by underscores, as in the content's dialogue files. */
    private const LINE_KEY = '/\A[a-z0-9]+(?:_[a-z0-9]+)*\z/';

    /**
     * @param array<string, PatrolEvent> $events The story events, by id, in the file's order.
     * @param array<string, non-empty-list<string>> $sets The sets, in order, each with its event ids.
     * @param list<string> $briefings The briefings' story files, in order.
     * @param array<string, BossRun> $runs The boss runs, in order.
     * @param array<string, Slot> $bossGear The boss gear's slots, by item id.
     * @param array<string, Job> $bounties The jobs on the safehouse board, by id, in the file's order.
     */
    private function __construct(
        public readonly array $events,
        public readonly array $sets,
        public readonly ?NightPlan $night,
        public readonly array $briefings,
        public readonly array $runs,
        public readonly array $bossGear,
        public readonly ?string $closing,
        public readonly array $bounties,
        public readonly ?string $secondWind,
    ) {
    }

    /**
     * No story at all: no invasion night, no sets, no briefings. For tests of other logic. The
     * game always loads config/story.php.
     */
    public static function none(): self
    {
        return new self([], [], null, [], [], [], null, [], null);
    }

    /**
     * Read the file's arrays. The story events come already read, the way config/events.php is.
     *
     * @param array<array-key, mixed> $data The array config/story.php returns.
     * @param array<string, PatrolEvent> $events The story events, read from $data['events'].
     * @param array<string, Enemy> $enemies
     * @param list<string> $gearIds Every item id in config/gear.php.
     * @param list<string> $problems
     */
    public static function from(array $data, array $events, array $enemies, array $gearIds, array &$problems): self
    {
        $where = self::FILE;
        if (array_keys($data) !== self::KEYS) {
            $problems[] = sprintf('%s: must hold %s, in that order, nothing else.', $where, implode(', ', self::KEYS));

            return self::none();
        }

        $sets = self::setsFrom($data['sets'], $events, $problems);
        $night = self::nightFrom($data['invasion_night'], $enemies, $problems);
        $briefings = self::idsFrom($data['briefings'], 'briefings', $problems);
        $bossGear = self::bossGearFrom($data['boss_gear'], $gearIds, $problems);
        $runs = self::runsFrom($data['runs'], $enemies, $bossGear, $problems);
        $closing = self::idFrom($data['closing'], 'closing', $problems);
        $bounties = self::bountiesFrom($data['bounties'], $problems);
        $secondWind = self::idFrom($data['second_wind'], 'second_wind', $problems);

        if ($sets !== [] && $briefings !== [] && count($sets) !== count($briefings) + 1) {
            $problems[] = sprintf(
                '%s: there must be one set more than there are briefings: one after invasion night, one after each briefing but the last, and one after the first run. There are %d sets and %d briefings.',
                $where,
                count($sets),
                count($briefings),
            );
        }

        return new self($events, $sets, $night, $briefings, $runs, $bossGear, $closing, $bounties, $secondWind);
    }

    /**
     * True when there is no story: see none().
     */
    public function isEmpty(): bool
    {
        return $this->night === null;
    }

    public function event(string $id): ?PatrolEvent
    {
        return $this->events[$id] ?? null;
    }

    /**
     * The set ids, in order.
     *
     * @return list<string>
     */
    public function setIds(): array
    {
        return array_keys($this->sets);
    }

    /**
     * The set the event is in, or null when it is not a story event.
     */
    public function setOf(string $eventId): ?string
    {
        foreach ($this->sets as $set => $events) {
            if (in_array($eventId, $events, true)) {
                return $set;
            }
        }

        return null;
    }

    /**
     * The first boss run. Its win opens the last set.
     */
    public function firstRun(): ?BossRun
    {
        return array_values($this->runs)[0] ?? null;
    }

    /**
     * @param array<string, PatrolEvent> $events
     * @param list<string> $problems
     * @return array<string, non-empty-list<string>>
     */
    private static function setsFrom(mixed $data, array $events, array &$problems): array
    {
        $where = self::FILE . ': sets';
        if (!is_array($data) || $data === [] || array_is_list($data)) {
            $problems[] = sprintf('%s must hold the sets, in order, keyed by set id.', $where);

            return [];
        }

        $sets = [];
        $seen = [];
        foreach ($data as $set => $ids) {
            $set = (string) $set;
            if (!self::isId($set)) {
                $problems[] = sprintf('%s: "%s" is not an id.', $where, $set);
                continue;
            }
            if (!is_array($ids) || $ids === [] || !array_is_list($ids)) {
                $problems[] = sprintf('%s: %s must be a list of story event ids.', $where, $set);
                continue;
            }
            $list = [];
            foreach ($ids as $id) {
                if (!is_string($id) || !isset($events[$id])) {
                    $problems[] = sprintf('%s: %s holds "%s", which is not a story event in events.', $where, $set, is_string($id) ? $id : gettype($id));
                    continue;
                }
                if (isset($seen[$id])) {
                    $problems[] = sprintf('%s: %s is in %s and %s. Each event is in one set.', $where, $id, $seen[$id], $set);
                    continue;
                }
                $seen[$id] = $set;
                $list[] = $id;
            }
            if ($list !== []) {
                $sets[$set] = $list;
            }
        }

        foreach (array_keys($events) as $id) {
            if (!isset($seen[$id])) {
                $problems[] = sprintf('%s: the story event %s is in no set, so it would never show.', $where, $id);
            }
        }

        return $sets;
    }

    /**
     * @param array<string, Enemy> $enemies
     * @param list<string> $problems
     */
    private static function nightFrom(mixed $data, array $enemies, array &$problems): ?NightPlan
    {
        $where = self::FILE . ': invasion_night';
        if (!is_array($data) || array_keys($data) !== self::NIGHT_KEYS) {
            $problems[] = sprintf('%s must hold %s, in that order, nothing else.', $where, implode(', ', self::NIGHT_KEYS));

            return null;
        }

        $cards = self::idFrom($data['cards'], 'invasion_night.cards', $problems);
        $lines = self::idFrom($data['lines'], 'invasion_night.lines', $problems);
        $fightAfter = is_int($data['fight_after']) && $data['fight_after'] >= 1 ? $data['fight_after'] : null;
        if ($fightAfter === null) {
            $problems[] = sprintf('%s: fight_after must be a whole number, 1 or more: the number of cards before the fight.', $where);
        }
        $enemy = is_string($data['enemy']) && isset($enemies[$data['enemy']]) ? $data['enemy'] : null;
        if ($enemy === null) {
            $problems[] = sprintf('%s: enemy must name an enemy from config/enemies.php.', $where);
        }
        $steps = self::stepsFrom($data['steps'], $where, $problems);

        if ($cards === null || $lines === null || $fightAfter === null || $enemy === null || $steps === null) {
            return null;
        }

        return new NightPlan($cards, $fightAfter, $enemy, $lines, $steps);
    }

    /**
     * The guided fight's steps, or null when any is wrong.
     *
     * @param list<string> $problems
     * @return non-empty-array<string, Move>|null
     */
    private static function stepsFrom(mixed $data, string $where, array &$problems): ?array
    {
        if (!is_array($data) || $data === [] || array_is_list($data)) {
            $problems[] = sprintf('%s: steps must hold the steps, in order, each a line list name and the move it asks for.', $where);

            return null;
        }

        $steps = [];
        $ok = true;
        foreach ($data as $line => $move) {
            $line = (string) $line;
            $parsed = is_string($move) ? Move::tryFrom($move) : null;
            if (preg_match(self::LINE_KEY, $line) !== 1 || in_array($line, [NightPlan::CONTACT, NightPlan::WIN], true)) {
                $problems[] = sprintf('%s: step "%s" needs a line list name: lowercase words joined by underscores, not "contact" or "win".', $where, $line);
                $ok = false;
            } elseif ($parsed === null || in_array($parsed, [Move::FallBack, Move::FightItOut], true)) {
                $problems[] = sprintf('%s: step "%s" must ask for attack, aim, take-cover or bandage.', $where, $line);
                $ok = false;
            } else {
                $steps[$line] = $parsed;
            }
        }

        if ($ok && end($steps) !== Move::Attack) {
            $problems[] = sprintf('%s: the last step must ask for attack: it finishes the fight.', $where);
            $ok = false;
        }

        return $ok && $steps !== [] ? $steps : null;
    }

    /**
     * @param list<string> $gearIds
     * @param list<string> $problems
     * @return array<string, Slot>
     */
    private static function bossGearFrom(mixed $data, array $gearIds, array &$problems): array
    {
        $where = self::FILE . ': boss_gear';
        if (!is_array($data) || $data === [] || array_is_list($data)) {
            $problems[] = sprintf('%s must hold the boss gear, keyed by item id, each with its slot.', $where);

            return [];
        }

        $gear = [];
        foreach ($data as $id => $slot) {
            $id = (string) $id;
            $parsed = is_string($slot) ? Slot::tryFrom($slot) : null;
            if (!self::isId($id)) {
                $problems[] = sprintf('%s: "%s" is not an id.', $where, $id);
            } elseif (in_array($id, $gearIds, true)) {
                $problems[] = sprintf('%s: config/gear.php has %s too. Each item id is used once.', $where, $id);
            } elseif ($parsed === null || $parsed === Slot::Kit) {
                $problems[] = sprintf('%s: %s must be a "weapon" or "armor".', $where, $id);
            } else {
                $gear[$id] = $parsed;
            }
        }

        return $gear;
    }

    /**
     * @param array<string, Enemy> $enemies
     * @param array<string, Slot> $bossGear
     * @param list<string> $problems
     * @return array<string, BossRun>
     */
    private static function runsFrom(mixed $data, array $enemies, array $bossGear, array &$problems): array
    {
        $where = self::FILE . ': runs';
        if (!is_array($data) || $data === [] || array_is_list($data)) {
            $problems[] = sprintf('%s must hold the boss runs, in order, keyed by run id.', $where);

            return [];
        }

        $runs = [];
        foreach ($data as $id => $run) {
            $id = (string) $id;
            $at = sprintf('%s: %s', $where, $id);
            if (!self::isId($id)) {
                $problems[] = sprintf('%s: "%s" is not an id.', $where, $id);
                continue;
            }
            if (!is_array($run) || array_keys($run) !== self::RUN_KEYS) {
                $problems[] = sprintf('%s must hold %s, in that order, nothing else.', $at, implode(', ', self::RUN_KEYS));
                continue;
            }

            $guards = self::guardsFrom($run['guards'], $enemies, $at, $problems);
            $boss = self::idFrom($run['boss'], 'runs.' . $id . '.boss', $problems);
            if ($boss !== null && isset($enemies[$boss])) {
                $problems[] = sprintf('%s: the boss %s is in config/enemies.php. A boss has its own numbers, in the bosses section of config/balance.php.', $at, $boss);
                $boss = null;
            }
            $fightsAfter = self::fightsAfterFrom($run['fights_after'], $at, $problems);
            $signature = is_string($run['signature']) ? SignatureMove::tryFrom($run['signature']) : null;
            if ($signature === null) {
                $problems[] = sprintf('%s: signature must be %s.', $at, implode(' or ', array_map(static fn (SignatureMove $move): string => $move->value, SignatureMove::cases())));
            }
            $gear = is_string($run['gear']) && isset($bossGear[$run['gear']]) ? $run['gear'] : null;
            if ($gear === null) {
                $problems[] = sprintf('%s: gear must name boss gear from boss_gear.', $at);
            }

            if ($guards !== null && $boss !== null && $fightsAfter !== null && $signature !== null && $gear !== null) {
                $runs[$id] = new BossRun($id, $guards, $boss, $fightsAfter, $signature, $gear);
            }
        }

        return $runs;
    }

    /**
     * Where a run's fights come among its cards: for each fight, in order, the number of the card it
     * follows, from 1, rising or level. Null when they are wrong. bin/content-check checks them
     * against the run's cards: the last must be the last card.
     *
     * @param list<string> $problems
     * @return list<int>|null
     */
    private static function fightsAfterFrom(mixed $data, string $at, array &$problems): ?array
    {
        $rule = sprintf(
            '%s: fights_after must list %d whole numbers, 1 or more, rising or level: for each fight, the number of the card it follows.',
            $at,
            BossRun::FIGHTS,
        );
        if (!is_array($data) || !array_is_list($data) || count($data) !== BossRun::FIGHTS) {
            $problems[] = $rule;

            return null;
        }

        $after = [];
        $before = 1;
        foreach ($data as $card) {
            if (!is_int($card) || $card < $before) {
                $problems[] = $rule;

                return null;
            }
            $after[] = $card;
            $before = $card;
        }

        return $after;
    }

    /**
     * A run's guards, or null when they are wrong.
     *
     * @param array<string, Enemy> $enemies
     * @param list<string> $problems
     * @return list<string>|null
     */
    private static function guardsFrom(mixed $data, array $enemies, string $at, array &$problems): ?array
    {
        if (!is_array($data) || !array_is_list($data) || count($data) !== self::GUARDS) {
            $problems[] = sprintf('%s: guards must list %d enemy ids.', $at, self::GUARDS);

            return null;
        }

        $guards = [];
        foreach ($data as $guard) {
            if (!is_string($guard) || !isset($enemies[$guard])) {
                $problems[] = sprintf('%s: each guard must name an enemy from config/enemies.php.', $at);

                return null;
            }
            $guards[] = $guard;
        }

        return $guards;
    }

    /**
     * The jobs on the safehouse board, by id. Each needs its kind (see Job).
     *
     * @param list<string> $problems
     * @return array<string, Job>
     */
    private static function bountiesFrom(mixed $data, array &$problems): array
    {
        if (!is_array($data) || $data === [] || array_is_list($data)) {
            $problems[] = sprintf('%s: bounties must give each job, by id, its kind.', self::FILE);

            return [];
        }

        $jobs = [];
        foreach ($data as $id => $job) {
            $id = (string) $id;
            if (!self::isId($id)) {
                $problems[] = sprintf('%s: bounties holds "%s", which is not an id.', self::FILE, $id);
                continue;
            }
            $job = Job::from($id, $job, self::FILE, $problems);
            if ($job !== null) {
                $jobs[$id] = $job;
            }
        }

        return $jobs;
    }

    /**
     * @param list<string> $problems
     * @return list<string>
     */
    private static function idsFrom(mixed $data, string $key, array &$problems): array
    {
        if (!is_array($data) || $data === [] || !array_is_list($data)) {
            $problems[] = sprintf('%s: %s must be a list of ids.', self::FILE, $key);

            return [];
        }

        $ids = [];
        foreach ($data as $id) {
            if (!is_string($id) || !self::isId($id)) {
                $problems[] = sprintf('%s: %s holds "%s", which is not an id.', self::FILE, $key, is_string($id) ? $id : gettype($id));
            } elseif (in_array($id, $ids, true)) {
                $problems[] = sprintf('%s: %s holds %s twice.', self::FILE, $key, $id);
            } else {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param list<string> $problems
     */
    private static function idFrom(mixed $value, string $key, array &$problems): ?string
    {
        if (!is_string($value) || !self::isId($value)) {
            $problems[] = sprintf('%s: %s must be an id: lowercase words joined by hyphens.', self::FILE, $key);

            return null;
        }

        return $value;
    }

    private static function isId(string $id): bool
    {
        return preg_match(ContentLoader::ID, $id) === 1 && preg_match('/[a-z]/', $id) === 1;
    }
}
