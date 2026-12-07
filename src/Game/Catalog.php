<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Gear\GearSpec;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Story\StoryBook;
use FreeCountry\Net\NetBook;

/**
 * The game logic for enemies, patrol events, gear, the story path and the radio net, by id, read from
 * config/enemies.php, config/events.php, config/gear.php, config/story.php and config/net.php. The
 * rules for each file are in its header.
 *
 * The files are checked when they load, and every problem is reported at once. The words that
 * go with each id live in the content folder. bin/content-check checks that the two agree.
 */
final class Catalog
{
    public const ENEMIES_FILE = 'enemies.php';

    public const EVENTS_FILE = 'events.php';

    public const GEAR_FILE = 'gear.php';

    public const STORY_FILE = StoryBook::FILE;

    public const NET_FILE = NetBook::FILE;

    /** Effects that take a size: "small" or "medium". */
    private const SIZED_EFFECTS = ['gain_supplies', 'lose_supplies', 'gain_health', 'lose_health'];

    private const FIGHT = 'fight';

    private const ID_RULE = 'Use lowercase words joined by hyphens, with at least one letter.';

    /**
     * @param non-empty-array<string, Enemy> $enemies
     * @param non-empty-array<string, PatrolEvent> $events
     * @param array<string, non-empty-list<string>> $gear
     * @param array<string, GearSpec> $gearItems
     */
    private function __construct(
        private readonly array $enemies,
        private readonly array $events,
        private readonly array $gear,
        private readonly array $gearItems,
        private readonly StoryBook $story,
        private readonly NetBook $net,
    ) {
    }

    /**
     * Load the five files from a folder, normally the project's config/.
     */
    public static function load(string $configDir): self
    {
        return self::fromArrays(
            self::read($configDir . '/' . self::ENEMIES_FILE),
            self::read($configDir . '/' . self::EVENTS_FILE),
            self::read($configDir . '/' . self::GEAR_FILE),
            self::read($configDir . '/' . self::STORY_FILE),
            self::read($configDir . '/' . self::NET_FILE),
        );
    }

    /**
     * @param array<array-key, mixed> $enemies The array config/enemies.php returns.
     * @param array<array-key, mixed> $events The array config/events.php returns.
     * @param array<array-key, mixed> $gear The array config/gear.php returns.
     * @param array<array-key, mixed> $story The array config/story.php returns, or [] for no story.
     * @param array<array-key, mixed> $net The array config/net.php returns, or [] for no net.
     */
    public static function fromArrays(array $enemies, array $events, array $gear = [], array $story = [], array $net = []): self
    {
        $problems = [];
        $enemyList = self::enemiesFrom($enemies, $problems);
        $eventList = self::eventsFrom($events, $enemyList, self::EVENTS_FILE, $problems);
        $gearItems = [];
        $gearList = self::gearFrom($gear, $gearItems, $problems);
        $storyBook = $story === [] ? StoryBook::none() : self::storyFrom($story, $enemyList, $eventList, array_keys($gearItems), $problems);
        $netBook = $net === [] ? NetBook::none() : NetBook::from($net, array_keys($storyBook->runs), $problems);

        if ($problems !== [] || $enemyList === [] || $eventList === []) {
            throw new CatalogException(implode("\n", $problems));
        }

        return new self($enemyList, $eventList, $gearList, $gearItems, $storyBook, $netBook);
    }

    /**
     * @return non-empty-array<string, Enemy>
     */
    public function enemies(): array
    {
        return $this->enemies;
    }

    public function enemy(string $id): Enemy
    {
        return $this->enemies[$id] ?? throw new CatalogException(sprintf('No enemy "%s".', $id));
    }

    /**
     * @return non-empty-array<string, PatrolEvent>
     */
    public function events(): array
    {
        return $this->events;
    }

    /**
     * A patrol event or a story event, by id.
     */
    public function event(string $id): PatrolEvent
    {
        return $this->events[$id] ?? $this->story->event($id) ?? throw new CatalogException(sprintf('No event "%s".', $id));
    }

    /**
     * The story path's logic, from config/story.php.
     */
    public function story(): StoryBook
    {
        return $this->story;
    }

    /**
     * The radio net's logic, from config/net.php.
     */
    public function net(): NetBook
    {
        return $this->net;
    }

    /**
     * The gear ids, by content file: the item ids in gear/<key>.json, lowest tier or grade first.
     *
     * @return array<string, non-empty-list<string>>
     */
    public function gear(): array
    {
        return $this->gear;
    }

    /**
     * Every gear item as config/gear.php gives it, by id, in the file's order. Armory gives each
     * its level and numbers.
     *
     * @return array<string, GearSpec>
     */
    public function gearItems(): array
    {
        return $this->gearItems;
    }

    /**
     * An id as content files use them, with at least one letter so it stays a text key in PHP.
     */
    private static function isId(string $id): bool
    {
        return preg_match(ContentLoader::ID, $id) === 1 && preg_match('/[a-z]/', $id) === 1;
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function read(string $path): array
    {
        if (!is_file($path)) {
            throw new CatalogException(sprintf('Game logic file not found: %s', $path));
        }

        $data = (static fn (string $file): mixed => require $file)($path);
        if (!is_array($data)) {
            throw new CatalogException(sprintf('%s must return an array.', basename($path)));
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $problems
     * @return array<string, Enemy>
     */
    private static function enemiesFrom(array $data, array &$problems): array
    {
        $where = self::ENEMIES_FILE;
        if ($data === []) {
            $problems[] = sprintf('%s: no enemies.', $where);
        }

        $enemies = [];
        foreach ($data as $id => $enemy) {
            $id = (string) $id;
            if (!self::isId($id)) {
                $problems[] = sprintf('%s: "%s" is not an id. %s', $where, $id, self::ID_RULE);
                continue;
            }
            if (!is_array($enemy) || array_keys($enemy) !== ['faction', 'role']) {
                $problems[] = sprintf('%s: %s must hold "faction" and then "role", nothing else.', $where, $id);
                continue;
            }

            $faction = is_string($enemy['faction']) ? Faction::tryFrom($enemy['faction']) : null;
            $role = is_string($enemy['role']) ? Role::tryFrom($enemy['role']) : null;
            if ($faction === null) {
                $problems[] = sprintf('%s: %s has an unknown faction.', $where, $id);
            }
            if ($role === null) {
                $problems[] = sprintf('%s: %s has an unknown role.', $where, $id);
            }
            if ($faction !== null && $role !== null) {
                $enemies[$id] = new Enemy($id, $faction, $role);
            }
        }

        return $enemies;
    }

    /**
     * Gear files and their items. Every id is used once, across all the files.
     *
     * @param array<array-key, mixed> $data
     * @param array<string, GearSpec> $items Filled with every item, by id.
     * @param list<string> $problems
     * @return array<string, non-empty-list<string>>
     */
    private static function gearFrom(array $data, array &$items, array &$problems): array
    {
        $where = self::GEAR_FILE;
        $gear = [];
        $seen = [];
        foreach ($data as $file => $fileItems) {
            $file = (string) $file;
            if (!self::isId($file)) {
                $problems[] = sprintf('%s: "%s" is not an id. %s', $where, $file, self::ID_RULE);
                continue;
            }
            if (!is_array($fileItems) || $fileItems === [] || array_is_list($fileItems)) {
                $problems[] = sprintf('%s: %s must hold its items, keyed by item id.', $where, $file);
                continue;
            }

            $ids = [];
            foreach ($fileItems as $id => $item) {
                $id = (string) $id;
                if (!self::isId($id)) {
                    $problems[] = sprintf('%s: %s holds "%s", which is not an id. %s', $where, $file, $id, self::ID_RULE);
                    continue;
                }
                if (isset($seen[$id])) {
                    $problems[] = sprintf('%s: %s holds "%s", which %s holds too. Each item id is used once.', $where, $file, $id, $seen[$id]);
                    continue;
                }
                $seen[$id] = $file;
                $spec = self::gearSpecFrom($id, $file, $item, sprintf('%s: %s, %s', $where, $file, $id), $problems);
                if ($spec !== null) {
                    $items[$id] = $spec;
                    $ids[] = $id;
                }
            }
            if ($ids !== []) {
                $gear[$file] = $ids;
            }
        }

        return $gear;
    }

    /**
     * One item: a weapon or armor with its tier, and its faction if it is a drop, or kit with
     * its kind and grade.
     *
     * @param list<string> $problems
     */
    private static function gearSpecFrom(string $id, string $file, mixed $item, string $at, array &$problems): ?GearSpec
    {
        $slot = is_array($item) && is_string($item['slot'] ?? null) ? Slot::tryFrom($item['slot']) : null;
        if (!is_array($item) || $slot === null) {
            $problems[] = sprintf('%s: give its slot first: "weapon", "armor" or "kit".', $at);

            return null;
        }

        $keys = array_keys($item);
        if ($slot === Slot::Kit) {
            if ($keys !== ['slot', 'kit', 'grade']) {
                $problems[] = sprintf('%s: kit holds "slot", "kit" and then "grade", nothing else.', $at);

                return null;
            }
            $kind = is_string($item['kit']) ? KitKind::tryFrom($item['kit']) : null;
            $grade = $item['grade'];
            if ($kind === null) {
                $problems[] = sprintf('%s: kit must be "scope", "trauma-kit", "insert" or "radio".', $at);
            }
            if (!is_int($grade) || $grade < 1) {
                $problems[] = sprintf('%s: grade must be a whole number, 1 or more.', $at);
            }

            return $kind !== null && is_int($grade) && $grade >= 1 ? new GearSpec($id, $file, $slot, kit: $kind, grade: $grade) : null;
        }

        if ($keys !== ['slot', 'tier'] && $keys !== ['slot', 'tier', 'faction']) {
            $problems[] = sprintf('%s: a weapon or armor holds "slot" and "tier", and "faction" for a drop, nothing else.', $at);

            return null;
        }
        $tier = $item['tier'];
        $faction = array_key_exists('faction', $item) ? (is_string($item['faction']) ? Faction::tryFrom($item['faction']) : null) : false;
        if (!is_int($tier) || $tier < 1) {
            $problems[] = sprintf('%s: tier must be a whole number, 1 or more.', $at);
        }
        if ($faction === null) {
            $problems[] = sprintf('%s: has an unknown faction.', $at);
        }

        return is_int($tier) && $tier >= 1 && $faction !== null
            ? new GearSpec($id, $file, $slot, $tier, $faction === false ? null : $faction)
            : null;
    }

    /**
     * The story path. Its events are read like config/events.php's, and their ids are used once,
     * across both files.
     *
     * @param array<array-key, mixed> $data
     * @param array<string, Enemy> $enemies
     * @param array<string, PatrolEvent> $events The patrol events.
     * @param list<string> $gearIds
     * @param list<string> $problems
     */
    private static function storyFrom(array $data, array $enemies, array $events, array $gearIds, array &$problems): StoryBook
    {
        $storyEvents = [];
        if (is_array($data['events'] ?? null)) {
            $storyEvents = self::eventsFrom($data['events'], $enemies, self::STORY_FILE . ': events', $problems);
        } else {
            $problems[] = sprintf('%s: events must hold the story events, keyed by id.', self::STORY_FILE);
        }
        foreach (array_keys(array_intersect_key($storyEvents, $events)) as $id) {
            $problems[] = sprintf('%s: %s is in %s too. Each event id is used once.', self::STORY_FILE, $id, self::EVENTS_FILE);
        }

        return StoryBook::from($data, $storyEvents, $enemies, $gearIds, $problems);
    }

    /**
     * @param array<array-key, mixed> $data
     * @param array<string, Enemy> $enemies
     * @param list<string> $problems
     * @return array<string, PatrolEvent>
     */
    private static function eventsFrom(array $data, array $enemies, string $where, array &$problems): array
    {
        if ($data === []) {
            $problems[] = sprintf('%s: no events.', $where);
        }

        $events = [];
        foreach ($data as $id => $choiceData) {
            $id = (string) $id;
            if (!self::isId($id)) {
                $problems[] = sprintf('%s: "%s" is not an id. %s', $where, $id, self::ID_RULE);
                continue;
            }
            if (!is_array($choiceData) || $choiceData === [] || array_is_list($choiceData) || count($choiceData) > ContentLoader::MAX_CHOICES) {
                $problems[] = sprintf('%s: %s must hold 1 to %d choices, keyed by choice id.', $where, $id, ContentLoader::MAX_CHOICES);
                continue;
            }

            $choices = [];
            foreach ($choiceData as $choiceId => $results) {
                $choiceId = (string) $choiceId;
                $at = sprintf('%s: %s, %s', $where, $id, $choiceId);
                if (!self::isId($choiceId)) {
                    $problems[] = sprintf('%s: "%s" is not an id. %s', $at, $choiceId, self::ID_RULE);
                    continue;
                }
                $choice = self::choiceFrom($choiceId, $results, $enemies, $at, $problems);
                if ($choice !== null) {
                    $choices[] = $choice;
                }
            }

            if ($choices !== [] && count($choices) === count($choiceData)) {
                $events[$id] = new PatrolEvent($id, $choices);
            }
        }

        return $events;
    }

    /**
     * @param array<string, Enemy> $enemies
     * @param list<string> $problems
     */
    private static function choiceFrom(string $id, mixed $results, array $enemies, string $at, array &$problems): ?Choice
    {
        $keys = is_array($results) ? array_keys($results) : null;

        if ($keys === ['always']) {
            $always = self::outcomeFrom($results['always'] ?? null, $enemies, $at . ', always', $problems);

            return $always !== null ? new Choice($id, $always) : null;
        }

        if ($keys === ['usually', 'sometimes']) {
            $usually = self::outcomeFrom($results['usually'] ?? null, $enemies, $at . ', usually', $problems);
            $sometimes = self::outcomeFrom($results['sometimes'] ?? null, $enemies, $at . ', sometimes', $problems);

            return $usually !== null && $sometimes !== null ? new Choice($id, $usually, $sometimes) : null;
        }

        $problems[] = sprintf('%s: give one result, "always", or two, "usually" and then "sometimes".', $at);

        return null;
    }

    /**
     * @param array<string, Enemy> $enemies
     * @param list<string> $problems
     */
    private static function outcomeFrom(mixed $effects, array $enemies, string $at, array &$problems): ?Outcome
    {
        if (!is_array($effects) || ($effects !== [] && array_is_list($effects))) {
            $problems[] = sprintf('%s: must be a list of effects, like [\'gain_supplies\' => \'small\'], or [] for nothing.', $at);

            return null;
        }

        $sizes = [];
        $fight = null;
        $ok = true;
        foreach ($effects as $effect => $value) {
            $effect = (string) $effect;
            if (in_array($effect, self::SIZED_EFFECTS, true)) {
                $size = is_string($value) ? Size::tryFrom($value) : null;
                if ($size === null) {
                    $problems[] = sprintf('%s: %s must be "small" or "medium".', $at, $effect);
                    $ok = false;
                }
                $sizes[$effect] = $size;
            } elseif ($effect === self::FIGHT) {
                if (!is_string($value) || !isset($enemies[$value])) {
                    $problems[] = sprintf('%s: fight must name an enemy from %s.', $at, self::ENEMIES_FILE);
                    $ok = false;
                }
                $fight = is_string($value) ? $value : null;
            } else {
                $problems[] = sprintf('%s: unknown effect "%s".', $at, $effect);
                $ok = false;
            }
        }

        if ($fight !== null && count($effects) > 1) {
            $problems[] = sprintf('%s: a fight is the whole result. Give its rewards to the fight instead.', $at);
            $ok = false;
        }

        if (!$ok) {
            return null;
        }

        return new Outcome(
            $sizes['gain_supplies'] ?? null,
            $sizes['lose_supplies'] ?? null,
            $sizes['gain_health'] ?? null,
            $sizes['lose_health'] ?? null,
            $fight,
        );
    }
}
