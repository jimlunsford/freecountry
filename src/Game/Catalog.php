<?php

declare(strict_types=1);

namespace FreeCountry\Game;

use FreeCountry\Content\ContentLoader;

/**
 * The game logic for enemies and patrol events, by id, read from config/enemies.php and
 * config/events.php. The rules for both files are in their headers.
 *
 * Both files are checked when they load, and every problem is reported at once. The words that
 * go with each id live in the content folder. bin/content-check checks that the two agree.
 */
final class Catalog
{
    public const ENEMIES_FILE = 'enemies.php';

    public const EVENTS_FILE = 'events.php';

    /** Effects that take a size: "small" or "medium". */
    private const SIZED_EFFECTS = ['gain_supplies', 'lose_supplies', 'gain_health', 'lose_health'];

    private const FIGHT = 'fight';

    private const ID_RULE = 'Use lowercase words joined by hyphens, with at least one letter.';

    /**
     * @param non-empty-array<string, Enemy> $enemies
     * @param non-empty-array<string, PatrolEvent> $events
     */
    private function __construct(
        private readonly array $enemies,
        private readonly array $events,
    ) {
    }

    /**
     * Load both files from a folder, normally the project's config/.
     */
    public static function load(string $configDir): self
    {
        return self::fromArrays(
            self::read($configDir . '/' . self::ENEMIES_FILE),
            self::read($configDir . '/' . self::EVENTS_FILE),
        );
    }

    /**
     * @param array<array-key, mixed> $enemies The array config/enemies.php returns.
     * @param array<array-key, mixed> $events The array config/events.php returns.
     */
    public static function fromArrays(array $enemies, array $events): self
    {
        $problems = [];
        $enemyList = self::enemiesFrom($enemies, $problems);
        $eventList = self::eventsFrom($events, $enemyList, $problems);

        if ($problems !== [] || $enemyList === [] || $eventList === []) {
            throw new CatalogException(implode("\n", $problems));
        }

        return new self($enemyList, $eventList);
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

    public function event(string $id): PatrolEvent
    {
        return $this->events[$id] ?? throw new CatalogException(sprintf('No event "%s".', $id));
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
     * @param array<array-key, mixed> $data
     * @param array<string, Enemy> $enemies
     * @param list<string> $problems
     * @return array<string, PatrolEvent>
     */
    private static function eventsFrom(array $data, array $enemies, array &$problems): array
    {
        $where = self::EVENTS_FILE;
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
