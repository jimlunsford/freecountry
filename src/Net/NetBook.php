<?php

declare(strict_types=1);

namespace FreeCountry\Net;

use FreeCountry\Content\ContentLoader;

/**
 * The radio net's logic, by id, from config/net.php: the reactions in order, the titles and what
 * earns each, the kinds of event post and what makes each, the report reasons in order and the
 * link filter's top-level domains. The rules for the file are in its header. No words: they live in
 * the content folder under the same ids.
 *
 * Catalog loads it with the other logic files, and every problem is reported at once. Phase 5,
 * prompt 1 uses the reactions, the event posts and the link domains. The titles and the report
 * reasons are here so bin/content-check matches their ids now: prompt 2 builds titles on them and
 * prompt 3 the reports.
 */
final class NetBook
{
    public const FILE = 'net.php';

    private const KEYS = ['reactions', 'titles', 'event_posts', 'report_reasons', 'link_domains'];

    /** A title's card line is its list name with this after it, in dialogue/titles.json. */
    public const CARD = '_card';

    /** A top-level domain: lowercase letters, two or more. */
    private const DOMAIN = '/\A[a-z]{2,24}\z/';

    /**
     * @param list<string> $reactions The reactions' ids, in the order posts show them.
     * @param array<string, Title> $titles The titles, by id, in the file's order.
     * @param array<string, EventKind> $eventKinds The kinds of event post, by id, in the file's order.
     * @param list<string> $reportReasons The report reasons' ids, in order.
     * @param list<string> $linkDomains The top-level domains the link filter knows.
     */
    private function __construct(
        public readonly array $reactions,
        public readonly array $titles,
        public readonly array $eventKinds,
        public readonly array $reportReasons,
        public readonly array $linkDomains,
    ) {
    }

    /**
     * No net at all. For tests of other logic. The game always loads config/net.php.
     */
    public static function none(): self
    {
        return new self([], [], [], [], []);
    }

    /**
     * Read the file's arrays.
     *
     * @param array<array-key, mixed> $data The array config/net.php returns.
     * @param list<string> $runs The run ids in config/story.php.
     * @param list<string> $problems
     */
    public static function from(array $data, array $runs, array &$problems): self
    {
        if (array_keys($data) !== self::KEYS) {
            $problems[] = sprintf('%s: must hold %s, in that order, nothing else.', self::FILE, implode(', ', self::KEYS));

            return self::none();
        }

        $reactions = self::idsFrom($data['reactions'], 'reactions', $problems);
        $titles = self::titlesFrom($data['titles'], $runs, $problems);
        $kinds = self::kindsFrom($data['event_posts'], $runs, $problems);
        $reasons = self::idsFrom($data['report_reasons'], 'report_reasons', $problems);
        $domains = self::domainsFrom($data['link_domains'], $problems);

        return new self($reactions, $titles, $kinds, $reasons, $domains);
    }

    /**
     * True when there is no net: see none().
     */
    public function isEmpty(): bool
    {
        return $this->reactions === [];
    }

    public function isReaction(string $id): bool
    {
        return in_array($id, $this->reactions, true);
    }

    /**
     * The kind of event post a level-up makes, or null when there is none.
     */
    public function levelUp(): ?EventKind
    {
        foreach ($this->eventKinds as $kind) {
            if ($kind->when === Moment::LevelUp) {
                return $kind;
            }
        }

        return null;
    }

    /**
     * The kind of event post winning the run makes, or null when it makes none.
     */
    public function runWon(string $runId): ?EventKind
    {
        foreach ($this->eventKinds as $kind) {
            if ($kind->when === Moment::Won && $kind->run === $runId) {
                return $kind;
            }
        }

        return null;
    }

    public function eventKind(string $id): ?EventKind
    {
        return $this->eventKinds[$id] ?? null;
    }

    /**
     * A list's name in the content for an id: the id with underscores for hyphens, "personal_info".
     */
    public static function listName(string $id): string
    {
        return str_replace('-', '_', $id);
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
     * @param list<string> $runs
     * @param list<string> $problems
     * @return array<string, Title>
     */
    private static function titlesFrom(mixed $data, array $runs, array &$problems): array
    {
        if (!is_array($data) || $data === [] || array_is_list($data)) {
            $problems[] = sprintf('%s: titles must hold the titles, keyed by id.', self::FILE);

            return [];
        }

        $titles = [];
        foreach ($data as $id => $title) {
            $where = sprintf('%s: title %s', self::FILE, $id);
            if (!is_string($id) || !self::isId($id)) {
                $problems[] = sprintf('%s: titles holds "%s", which is not an id.', self::FILE, $id);
                continue;
            }
            if (str_ends_with(self::listName($id), self::CARD)) {
                $problems[] = sprintf('%s: its id can\'t end in "-card": its name\'s list would be another title\'s card line.', $where);
                continue;
            }
            if (!is_array($title) || !in_array(array_keys($title), [['town', 'when', 'run'], ['town', 'when']], true)) {
                $problems[] = sprintf('%s: must hold "town", "when" and, for "won", "run", in that order, nothing else.', $where);
                continue;
            }
            $town = $title['town'];
            if (!is_string($town) || !self::isId($town)) {
                $problems[] = sprintf('%s: "town" must be an id: lowercase words joined by hyphens.', $where);
                continue;
            }
            $when = self::momentFrom($title, [Moment::Won, Moment::Freed], $runs, $where, $problems);
            if ($when !== null) {
                $titles[$id] = new Title($id, $town, $when[0], $when[1]);
            }
        }

        $earned = [];
        foreach ($titles as $title) {
            $by = $title->town . ' ' . $title->when->value . ' ' . ($title->run ?? '');
            if (isset($earned[$by])) {
                $problems[] = sprintf('%s: titles %s and %s are earned by the same thing.', self::FILE, $earned[$by], $title->id);
            }
            $earned[$by] = $title->id;
        }

        return $titles;
    }

    /**
     * @param list<string> $runs
     * @param list<string> $problems
     * @return array<string, EventKind>
     */
    private static function kindsFrom(mixed $data, array $runs, array &$problems): array
    {
        if (!is_array($data) || $data === [] || array_is_list($data)) {
            $problems[] = sprintf('%s: event_posts must hold the kinds of event post, keyed by id.', self::FILE);

            return [];
        }

        $kinds = [];
        $made = [];
        foreach ($data as $id => $kind) {
            $where = sprintf('%s: event post %s', self::FILE, $id);
            if (!is_string($id) || !self::isId($id)) {
                $problems[] = sprintf('%s: event_posts holds "%s", which is not an id.', self::FILE, $id);
                continue;
            }
            if (!is_array($kind) || !in_array(array_keys($kind), [['when', 'run'], ['when']], true)) {
                $problems[] = sprintf('%s: must hold "when" and, for "won", "run", in that order, nothing else.', $where);
                continue;
            }
            $when = self::momentFrom($kind, [Moment::LevelUp, Moment::Won], $runs, $where, $problems);
            if ($when === null) {
                continue;
            }
            $by = $when[0]->value . ' ' . ($when[1] ?? '');
            if (isset($made[$by])) {
                $problems[] = sprintf('%s: %s makes it too. One moment makes one post.', $where, $made[$by]);
                continue;
            }
            $made[$by] = $id;
            $kinds[$id] = new EventKind($id, $when[0], $when[1]);
        }

        if ($kinds !== [] && !isset($made[Moment::LevelUp->value . ' '])) {
            $problems[] = sprintf('%s: event_posts needs a kind for "level-up".', self::FILE);
        }

        return $kinds;
    }

    /**
     * The moment an entry names, with its run: "won" needs a run in config/story.php, and the
     * others take none.
     *
     * @param array<array-key, mixed> $entry
     * @param list<Moment> $allowed
     * @param list<string> $runs
     * @param list<string> $problems
     * @return array{Moment, string|null}|null
     */
    private static function momentFrom(array $entry, array $allowed, array $runs, string $where, array &$problems): ?array
    {
        $when = is_string($entry['when'] ?? null) ? Moment::tryFrom($entry['when']) : null;
        if ($when === null || !in_array($when, $allowed, true)) {
            $problems[] = sprintf('%s: "when" must be %s.', $where, implode(' or ', array_map(static fn (Moment $moment): string => '"' . $moment->value . '"', $allowed)));

            return null;
        }

        $run = $entry['run'] ?? null;
        if ($when !== Moment::Won) {
            if ($run !== null) {
                $problems[] = sprintf('%s: only "won" takes a "run".', $where);

                return null;
            }

            return [$when, null];
        }
        if (!is_string($run) || !in_array($run, $runs, true)) {
            $problems[] = sprintf('%s: "won" needs "run", a run in config/story.php: %s.', $where, $runs === [] ? 'it has none' : implode(', ', $runs));

            return null;
        }

        return [$when, $run];
    }

    /**
     * @param list<string> $problems
     * @return list<string>
     */
    private static function domainsFrom(mixed $data, array &$problems): array
    {
        if (!is_array($data) || $data === [] || !array_is_list($data)) {
            $problems[] = sprintf('%s: link_domains must be a list of top-level domains, like "com".', self::FILE);

            return [];
        }

        $domains = [];
        foreach ($data as $domain) {
            if (!is_string($domain) || preg_match(self::DOMAIN, $domain) !== 1) {
                $problems[] = sprintf('%s: link_domains holds "%s". Write each in lowercase letters, without the dot.', self::FILE, is_string($domain) ? $domain : gettype($domain));
            } elseif (in_array($domain, $domains, true)) {
                $problems[] = sprintf('%s: link_domains holds %s twice.', self::FILE, $domain);
            } else {
                $domains[] = $domain;
            }
        }

        return $domains;
    }

    private static function isId(string $id): bool
    {
        return preg_match(ContentLoader::ID, $id) === 1 && preg_match('/[a-z]/', $id) === 1;
    }
}
