<?php

declare(strict_types=1);

namespace FreeCountry\Content;

use FreeCountry\Config\Config;
use FreeCountry\Support\Files;

/**
 * Reads story, dialogue, events, gear and filter lists from a content folder.
 *
 * The folder is the private content repo on the server, or content-sample/ everywhere else.
 * Both use the same layout and JSON format, documented in docs/content-format.md:
 *
 *   content.json          The manifest. Says which format version the folder uses.
 *   story/<id>.json       Story passages, or scene cards shown one a screen.
 *   dialogue/<id>.json    Lines a character can say.
 *   events/<id>.json      Things that happen on patrol, with choices.
 *   gear/<id>.json        Gear names and card lines, a group to a file.
 *   filters/<id>.json     Word lists, such as the slur filter.
 *
 * Every file is checked against the format when it loads. bin/content-check checks a
 * whole folder at once, so mistakes show up before they reach players.
 */
final class ContentLoader
{
    /** The format version this code understands. content.json must match. */
    public const FORMAT = 4;

    public const MANIFEST = 'content.json';

    public const TYPES = ['story', 'dialogue', 'events', 'gear', 'filters'];

    /** File ids: lowercase letters and digits, words joined by hyphens. */
    public const ID = '/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/';

    /** Keys inside dialogue "lines": lowercase words joined by underscores. */
    private const LINE_KEY = '/\A[a-z0-9]+(?:_[a-z0-9]+)*\z/';

    /** A scene shows at most four buttons, so an event has at most four choices. */
    public const MAX_CHOICES = 4;

    /** Fields a choice may hold. "text" and "sometimes" are optional. */
    private const CHOICE_FIELDS = ['id', 'label', 'text', 'sometimes'];

    /** Fields a gear item may hold. "card" is optional when the file has one for every item. */
    private const ITEM_FIELDS = ['id', 'name', 'card'];

    /**
     * Fields a scene card may hold. A card needs "paragraphs" or "backgrounds", or both: the
     * paragraphs show first, then the line for the player's background.
     */
    private const CARD_FIELDS = ['paragraphs', 'backgrounds', 'label'];

    /**
     * Every file may carry a "note" for writers. The game ignores it. A story file holds a passage,
     * "title" and "paragraphs", or scene cards, "cards" and an optional "order", never both.
     */
    private const FIELDS = [
        'story' => ['id', 'note', 'title', 'paragraphs', 'cards', 'order'],
        'dialogue' => ['id', 'note', 'speaker', 'name_in_line', 'lines'],
        'events' => ['id', 'note', 'title', 'text', 'choices', 'intel'],
        'gear' => ['id', 'note', 'card', 'items'],
        'filters' => ['id', 'note', 'contains', 'whole_word'],
    ];

    /** @var array<string, array<array-key, mixed>> Loaded files, keyed by "type/id". */
    private array $cache = [];

    private bool $manifestChecked = false;

    public function __construct(private readonly string $root)
    {
    }

    public static function fromConfig(Config $config, string $projectRoot): self
    {
        return new self($config->contentPath($projectRoot));
    }

    public function root(): string
    {
        return $this->root;
    }

    /**
     * A story passage: a title and its paragraphs. A story file that holds scene cards is read
     * with cards() instead.
     *
     * @return array{id: string, title: string, paragraphs: list<string>}
     */
    public function story(string $id): array
    {
        $data = $this->get('story', $id);
        if (array_key_exists('cards', $data)) {
            throw new ContentException(sprintf('story/%s.json holds scene cards, not a passage.', $id));
        }

        return [
            'id' => $id,
            'title' => self::text($data['title'] ?? null),
            'paragraphs' => self::lines($data['paragraphs'] ?? null),
        ];
    }

    /**
     * A story file of scene cards, shown one a screen, in order. Each card has its paragraphs and
     * may have a line for each background, keyed by the background's id, and a label: a short line
     * for its button. "order" is Harlan's new order, when the cards end with one, or null.
     *
     * @return array{id: string, cards: non-empty-list<array{paragraphs: list<string>, backgrounds: array<string, string>, label: string|null}>, order: string|null}
     */
    public function cards(string $id): array
    {
        $data = $this->get('story', $id);
        $list = $data['cards'] ?? null;
        if (!is_array($list)) {
            throw new ContentException(sprintf('story/%s.json holds a passage, not scene cards.', $id));
        }

        $cards = [];
        foreach ($list as $card) {
            if (!is_array($card)) {
                continue;
            }
            $backgrounds = [];
            $lines = $card['backgrounds'] ?? null;
            foreach (is_array($lines) ? $lines : [] as $background => $line) {
                $backgrounds[(string) $background] = self::text($line);
            }
            $label = $card['label'] ?? null;
            $cards[] = [
                'paragraphs' => self::lines($card['paragraphs'] ?? null),
                'backgrounds' => $backgrounds,
                'label' => is_string($label) ? $label : null,
            ];
        }
        if ($cards === []) {
            throw new ContentException(sprintf('story/%s.json has no cards.', $id));
        }

        $order = $data['order'] ?? null;

        return ['id' => $id, 'cards' => $cards, 'order' => is_string($order) ? $order : null];
    }

    /**
     * A dialogue file. "name_in_line" is the speaker's name for use inside a line, like "the recon
     * scout", or null when the file has none. Enemies have one: the game puts it in place of
     * {enemy} and capitalizes it at the start of a line.
     *
     * @return array{id: string, speaker: string, name_in_line: string|null, lines: array<string, list<string>>}
     */
    public function dialogue(string $id): array
    {
        $data = $this->get('dialogue', $id);

        $lines = [];
        $groups = $data['lines'] ?? null;
        foreach (is_array($groups) ? $groups : [] as $key => $group) {
            $lines[(string) $key] = self::lines($group);
        }

        $nameInLine = $data['name_in_line'] ?? null;

        return [
            'id' => $id,
            'speaker' => self::text($data['speaker'] ?? null),
            'name_in_line' => is_string($nameInLine) ? $nameInLine : null,
            'lines' => $lines,
        ];
    }

    /**
     * One named list of lines from a dialogue file. A missing list is an error, so a content
     * folder that lacks a line the game needs fails loudly instead of showing nothing.
     *
     * @return non-empty-list<string>
     */
    public function dialogueLines(string $id, string $key): array
    {
        $lines = $this->dialogue($id)['lines'][$key] ?? [];
        if ($lines === []) {
            throw new ContentException(sprintf('dialogue/%s.json: no "%s" lines.', $id, $key));
        }

        return $lines;
    }

    /**
     * An event. In each choice, "text" is what the player reads after the usual result and
     * "sometimes" is what they read after the less likely one. Either list may be empty: then
     * that result shows only its numbers, with no line. "intel" is a story event's intel line,
     * which ends every result, or null.
     *
     * @return array{id: string, title: string, text: list<string>, choices: list<array{id: string, label: string, text: list<string>, sometimes: list<string>}>, intel: string|null}
     */
    public function event(string $id): array
    {
        $data = $this->get('events', $id);

        $choices = [];
        $list = $data['choices'] ?? null;
        foreach (is_array($list) ? $list : [] as $choice) {
            if (is_array($choice)) {
                $choices[] = [
                    'id' => self::text($choice['id'] ?? null),
                    'label' => self::text($choice['label'] ?? null),
                    'text' => self::lines($choice['text'] ?? null),
                    'sometimes' => self::lines($choice['sometimes'] ?? null),
                ];
            }
        }

        $intel = $data['intel'] ?? null;

        return [
            'id' => $id,
            'title' => self::text($data['title'] ?? null),
            'text' => self::lines($data['text'] ?? null),
            'choices' => $choices,
            'intel' => is_string($intel) ? $intel : null,
        ];
    }

    /**
     * A gear file: a group of items, each with its name and card line. An item with no card of
     * its own shows the file's "card", so each item here comes with the card it shows.
     *
     * @return array{id: string, items: list<array{id: string, name: string, card: string}>}
     */
    public function gear(string $id): array
    {
        $data = $this->get('gear', $id);
        $card = self::text($data['card'] ?? null);

        $items = [];
        $list = $data['items'] ?? null;
        foreach (is_array($list) ? $list : [] as $item) {
            if (is_array($item)) {
                $items[] = [
                    'id' => self::text($item['id'] ?? null),
                    'name' => self::text($item['name'] ?? null),
                    'card' => self::text($item['card'] ?? $card),
                ];
            }
        }

        return ['id' => $id, 'items' => $items];
    }

    /**
     * @return array{id: string, contains: list<string>, whole_word: list<string>}
     */
    public function filter(string $id): array
    {
        $data = $this->get('filters', $id);

        return [
            'id' => $id,
            'contains' => self::lines($data['contains'] ?? null),
            'whole_word' => self::lines($data['whole_word'] ?? null),
        ];
    }

    /**
     * Load one file, checked against the format.
     *
     * @return array<array-key, mixed>
     */
    public function get(string $type, string $id): array
    {
        self::checkType($type);
        if (preg_match(self::ID, $id) !== 1) {
            throw new ContentException(sprintf('Bad content id "%s".', $id));
        }

        $key = $type . '/' . $id;
        if (!isset($this->cache[$key])) {
            $problems = $this->checkManifest();
            $data = null;
            if ($problems === []) {
                $data = $this->readJson($type . '/' . $id . '.json', $problems);
            }
            if ($data !== null) {
                $problems = self::checkItem($type, $id, $data);
            }
            if ($problems !== [] || $data === null) {
                throw new ContentException(implode(' ', $problems));
            }
            $this->cache[$key] = $data;
        }

        return $this->cache[$key];
    }

    /**
     * Ids of every file of one type, sorted.
     *
     * @return list<string>
     */
    public function ids(string $type): array
    {
        self::checkType($type);

        $ids = [];
        foreach (Files::glob($this->root . '/' . $type . '/*.json') as $file) {
            $ids[] = basename($file, '.json');
        }
        // By id, not by file name: "bakalar" before "bakalar-won".
        sort($ids, SORT_STRING);

        return $ids;
    }

    /**
     * Check the whole folder. Returns every problem found, or an empty list.
     *
     * @return list<string>
     */
    public function validate(): array
    {
        if (!is_dir($this->root)) {
            return [sprintf('Content folder not found: %s', $this->root)];
        }

        $problems = $this->checkManifest();
        if ($problems !== []) {
            return $problems;
        }

        foreach (self::TYPES as $type) {
            if (!is_dir($this->root . '/' . $type)) {
                $problems[] = sprintf('Missing folder %s/.', $type);
                continue;
            }

            foreach (Files::glob($this->root . '/' . $type . '/*') as $path) {
                $file = $type . '/' . basename($path);
                $id = basename($path, '.json');

                if (!str_ends_with($path, '.json')) {
                    $problems[] = sprintf('%s: only .json files belong here.', $file);
                    continue;
                }
                if (preg_match(self::ID, $id) !== 1) {
                    $problems[] = sprintf(
                        '%s: file names use lowercase letters, digits and hyphens, like patrol-ambush.json.',
                        $file,
                    );
                    continue;
                }

                $fileProblems = [];
                $data = $this->readJson($file, $fileProblems);
                if ($data !== null) {
                    $fileProblems = self::checkItem($type, $id, $data);
                }
                array_push($problems, ...$fileProblems);
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private function checkManifest(): array
    {
        if ($this->manifestChecked) {
            return [];
        }

        $problems = [];
        $manifest = $this->readJson(self::MANIFEST, $problems);
        if ($manifest === null) {
            return $problems;
        }

        if (($manifest['format'] ?? null) !== self::FORMAT) {
            return [sprintf(
                '%s: "format" must be %d. This code reads content format %d.',
                self::MANIFEST,
                self::FORMAT,
                self::FORMAT,
            )];
        }

        $this->manifestChecked = true;

        return [];
    }

    /**
     * @param list<string> $problems Filled in when the file cannot be read.
     * @return array<array-key, mixed>|null
     */
    private function readJson(string $file, array &$problems): ?array
    {
        $path = $this->root . '/' . $file;
        if (!is_file($path)) {
            $problems[] = sprintf('%s: file not found in %s.', $file, $this->root);

            return null;
        }

        try {
            $data = json_decode((string) file_get_contents($path), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            $problems[] = sprintf('%s: not valid JSON (%s).', $file, $exception->getMessage());

            return null;
        }

        if (!is_array($data) || array_is_list($data)) {
            $problems[] = sprintf('%s: must hold one JSON object, in braces { }.', $file);

            return null;
        }

        return $data;
    }

    /**
     * Check one decoded file against the format for its type.
     *
     * @param array<array-key, mixed> $data
     * @return list<string>
     */
    private static function checkItem(string $type, string $id, array $data): array
    {
        $file = $type . '/' . $id . '.json';
        $problems = [];

        foreach (array_keys($data) as $key) {
            if (!in_array($key, self::FIELDS[$type], true)) {
                $problems[] = sprintf('%s: unknown field "%s".', $file, $key);
            }
        }

        if (($data['id'] ?? null) !== $id) {
            $problems[] = sprintf('%s: "id" must be "%s", the same as the file name.', $file, $id);
        }

        if (array_key_exists('note', $data) && !is_string($data['note'])) {
            $problems[] = sprintf('%s: "note" must be text.', $file);
        }

        switch ($type) {
            case 'story':
                if (array_key_exists('cards', $data)) {
                    foreach (['title', 'paragraphs'] as $field) {
                        if (array_key_exists($field, $data)) {
                            $problems[] = sprintf('%s: a file with "cards" has no "%s". Its cards hold the text.', $file, $field);
                        }
                    }
                    self::checkCards($data['cards'], $file, $problems);
                    if (array_key_exists('order', $data)) {
                        self::requireText($data, 'order', $file, $problems);
                    }
                    break;
                }
                if (array_key_exists('order', $data)) {
                    $problems[] = sprintf('%s: "order" goes only in a file with "cards".', $file);
                }
                self::requireText($data, 'title', $file, $problems);
                self::requireLines($data, 'paragraphs', $file, $problems);
                break;

            case 'dialogue':
                self::requireText($data, 'speaker', $file, $problems);
                if (array_key_exists('name_in_line', $data)) {
                    self::requireText($data, 'name_in_line', $file, $problems);
                }
                $lines = $data['lines'] ?? null;
                if (!is_array($lines) || $lines === [] || array_is_list($lines)) {
                    $problems[] = sprintf('%s: "lines" must be an object of named line lists.', $file);
                    break;
                }
                foreach ($lines as $key => $list) {
                    if (preg_match(self::LINE_KEY, (string) $key) !== 1) {
                        $problems[] = sprintf('%s: line name "%s" must be lowercase words joined by _.', $file, $key);
                    }
                    self::requireLines($lines, (string) $key, $file . ' lines', $problems);
                }
                break;

            case 'events':
                self::requireText($data, 'title', $file, $problems);
                self::requireLines($data, 'text', $file, $problems);
                self::checkChoices($data['choices'] ?? null, $file, $problems);
                if (array_key_exists('intel', $data)) {
                    self::requireText($data, 'intel', $file, $problems);
                }
                break;

            case 'gear':
                if (array_key_exists('card', $data)) {
                    self::requireText($data, 'card', $file, $problems);
                }
                self::checkItems($data['items'] ?? null, array_key_exists('card', $data), $file, $problems);
                break;

            case 'filters':
                foreach (['contains', 'whole_word'] as $field) {
                    self::requireTerms($data, $field, $file, $problems);
                }
                break;
        }

        return $problems;
    }

    /**
     * @param list<string> $problems
     */
    private static function checkChoices(mixed $choices, string $file, array &$problems): void
    {
        if (!is_array($choices) || !array_is_list($choices) || $choices === [] || count($choices) > self::MAX_CHOICES) {
            $problems[] = sprintf('%s: "choices" must be a list of 1 to %d choices.', $file, self::MAX_CHOICES);

            return;
        }

        $seen = [];
        foreach ($choices as $number => $choice) {
            $where = sprintf('%s choice %d', $file, $number + 1);
            if (!is_array($choice) || array_is_list($choice)) {
                $problems[] = sprintf('%s: must be an object.', $where);
                continue;
            }

            foreach (array_keys($choice) as $key) {
                if (!in_array($key, self::CHOICE_FIELDS, true)) {
                    $problems[] = sprintf('%s: unknown field "%s".', $where, $key);
                }
            }

            $choiceId = $choice['id'] ?? null;
            if (!is_string($choiceId) || preg_match(self::ID, $choiceId) !== 1) {
                $problems[] = sprintf('%s: "id" must be lowercase words joined by hyphens.', $where);
            } elseif (isset($seen[$choiceId])) {
                $problems[] = sprintf('%s: the id "%s" is used twice.', $where, $choiceId);
            } else {
                $seen[$choiceId] = true;
            }

            self::requireText($choice, 'label', $where, $problems);
            foreach (['text', 'sometimes'] as $field) {
                if (array_key_exists($field, $choice)) {
                    self::requireLines($choice, $field, $where, $problems);
                }
            }
        }
    }

    /**
     * A story file's scene cards: a list of one or more, each with paragraphs, a line for each
     * background, or both, and maybe a label.
     *
     * @param list<string> $problems
     */
    private static function checkCards(mixed $cards, string $file, array &$problems): void
    {
        if (!is_array($cards) || $cards === [] || !array_is_list($cards)) {
            $problems[] = sprintf('%s: "cards" must be a list of cards.', $file);

            return;
        }

        foreach ($cards as $number => $card) {
            $where = sprintf('%s card %d', $file, $number + 1);
            if (!is_array($card) || array_is_list($card)) {
                $problems[] = sprintf('%s: must be an object.', $where);
                continue;
            }

            foreach (array_keys($card) as $key) {
                if (!in_array($key, self::CARD_FIELDS, true)) {
                    $problems[] = sprintf('%s: unknown field "%s".', $where, $key);
                }
            }

            if (!array_key_exists('paragraphs', $card) && !array_key_exists('backgrounds', $card)) {
                $problems[] = sprintf('%s: needs "paragraphs", "backgrounds" or both.', $where);
            }
            if (array_key_exists('paragraphs', $card)) {
                self::requireLines($card, 'paragraphs', $where, $problems);
            }
            if (array_key_exists('backgrounds', $card)) {
                $backgrounds = $card['backgrounds'];
                if (!is_array($backgrounds) || $backgrounds === [] || array_is_list($backgrounds)) {
                    $problems[] = sprintf('%s: "backgrounds" must be an object of lines, keyed by background, like "nurse".', $where);
                } else {
                    foreach ($backgrounds as $background => $line) {
                        if (preg_match(self::LINE_KEY, (string) $background) !== 1) {
                            $problems[] = sprintf('%s: background "%s" must be a lowercase word.', $where, $background);
                        }
                        if (!is_string($line) || trim($line) === '') {
                            $problems[] = sprintf('%s: the "%s" line must be text and not empty.', $where, $background);
                        }
                    }
                }
            }
            if (array_key_exists('label', $card)) {
                self::requireText($card, 'label', $where, $problems);
            }
        }
    }

    /**
     * A gear file's items. Each needs an id, used once in the file, a name that doesn't start with
     * a small letter, and a card line: its own, or the file's when it has none.
     *
     * @param list<string> $problems
     */
    private static function checkItems(mixed $items, bool $fileHasCard, string $file, array &$problems): void
    {
        if (!is_array($items) || $items === [] || !array_is_list($items)) {
            $problems[] = sprintf('%s: "items" must be a list of items.', $file);

            return;
        }

        $seen = [];
        foreach ($items as $number => $item) {
            $where = sprintf('%s item %d', $file, $number + 1);
            if (!is_array($item) || array_is_list($item)) {
                $problems[] = sprintf('%s: must be an object.', $where);
                continue;
            }

            foreach (array_keys($item) as $key) {
                if (!in_array($key, self::ITEM_FIELDS, true)) {
                    $problems[] = sprintf('%s: unknown field "%s".', $where, $key);
                }
            }

            $itemId = $item['id'] ?? null;
            if (!is_string($itemId) || preg_match(self::ID, $itemId) !== 1) {
                $problems[] = sprintf('%s: "id" must be lowercase words joined by hyphens.', $where);
            } elseif (isset($seen[$itemId])) {
                $problems[] = sprintf('%s: the id "%s" is used twice.', $where, $itemId);
            } else {
                $seen[$itemId] = true;
            }

            self::requireText($item, 'name', $where, $problems);
            $name = $item['name'] ?? null;
            if (is_string($name) && preg_match('/^\p{Ll}/u', $name) === 1) {
                $problems[] = sprintf('%s: "name" starts with a small letter. Every gear name starts with a capital.', $where);
            }
            if (array_key_exists('card', $item)) {
                self::requireText($item, 'card', $where, $problems);
            } elseif (!$fileHasCard) {
                $problems[] = sprintf('%s: no "card". Give the item one, or give the file a "card" for every item.', $where);
            }
        }
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string> $problems
     */
    private static function requireText(array $data, string $field, string $where, array &$problems): void
    {
        $value = $data[$field] ?? null;
        if (!is_string($value) || trim($value) === '') {
            $problems[] = sprintf('%s: "%s" must be text and not empty.', $where, $field);
        }
    }

    /**
     * A non-empty list of non-empty strings.
     *
     * @param array<array-key, mixed> $data
     * @param list<string> $problems
     */
    private static function requireLines(array $data, string $field, string $where, array &$problems): void
    {
        $value = $data[$field] ?? null;
        if (!is_array($value) || $value === [] || !array_is_list($value)) {
            $problems[] = sprintf('%s: "%s" must be a list of text lines.', $where, $field);

            return;
        }

        foreach ($value as $line) {
            if (!is_string($line) || trim($line) === '') {
                $problems[] = sprintf('%s: every line in "%s" must be text and not empty.', $where, $field);

                return;
            }
        }
    }

    /**
     * A list of non-empty strings. The list itself may be empty.
     *
     * @param array<array-key, mixed> $data
     * @param list<string> $problems
     */
    private static function requireTerms(array $data, string $field, string $where, array &$problems): void
    {
        $value = $data[$field] ?? null;
        if (!is_array($value) || !array_is_list($value)) {
            $problems[] = sprintf('%s: "%s" must be a list, like [] or ["term"].', $where, $field);

            return;
        }

        foreach ($value as $term) {
            if (!is_string($term) || trim($term) === '') {
                $problems[] = sprintf('%s: every entry in "%s" must be text and not empty.', $where, $field);

                return;
            }
        }
    }

    /**
     * A text field from a file that already passed the format check.
     */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * A list of text lines from a file that already passed the format check.
     *
     * @return list<string>
     */
    private static function lines(mixed $value): array
    {
        $lines = [];
        foreach (is_array($value) ? $value : [] as $line) {
            if (is_string($line)) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    private static function checkType(string $type): void
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new ContentException(sprintf(
                'Unknown content type "%s". Use one of: %s.',
                $type,
                implode(', ', self::TYPES),
            ));
        }
    }
}
