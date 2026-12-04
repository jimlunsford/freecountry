<?php

declare(strict_types=1);

namespace FreeCountry\Content;

use FreeCountry\Game\Catalog;

/**
 * What the game needs from a content folder, beyond the format: the files and line lists it
 * reads, and events that match the game logic in config/events.php.
 *
 * bin/content-check runs this after the format check. The deploy runs bin/content-check on the
 * private content, so content that lacks something the game reads never goes live.
 */
final class ContentContract
{
    /** Story files the game reads. */
    public const STORY = ['intercept'];

    /** Filter files the game reads. */
    public const FILTERS = ['slurs', 'reserved-names'];

    /**
     * Dialogue files the game reads, with the line lists each must hold. Every enemy in
     * config/enemies.php also needs a dialogue file, with ENEMY_LINES.
     */
    public const DIALOGUE = [
        'starikov' => ['loudspeaker'],
        'harlan' => ['standing_orders'],
        'combat-log' => [
            'attack_hit', 'attack_miss', 'aim', 'aimed_shot_hit', 'aimed_shot_miss', 'take_cover', 'cover_hit',
            'bandage', 'bandage_empty', 'fall_back', 'fall_back_caught', 'enemy_miss', 'fight_it_out',
            'low_health', 'win', 'lose',
        ],
        'after-the-fight' => ['win', 'lose', 'out_until_reset', 'fell_back'],
        'aid-station' => [
            'walk_in', 'hurt', 'healed', 'not_enough_supplies', 'full_health', 'out_until_reset', 'after_reset',
        ],
    ];

    /**
     * The line lists in each enemy's dialogue file. The speaker is the enemy's shown name, and
     * the file also needs "name_in_line", the name for use inside a line.
     */
    public const ENEMY_LINES = ['card', 'contact', 'attack', 'down'];

    /** The only placeholders the game fills in, written in braces: {dmg}. */
    public const PLACEHOLDERS = ['enemy', 'dmg', 'heal', 'cost', 'hp', 'xp', 'supplies'];

    /**
     * Every way the folder falls short of what the game reads. Run it on a folder that passed
     * the format check.
     *
     * @return list<string>
     */
    public static function problems(ContentLoader $content, Catalog $catalog): array
    {
        try {
            return [
                ...self::missing($content, 'story', self::STORY),
                ...self::missing($content, 'filters', self::FILTERS),
                ...self::dialogueProblems($content, $catalog),
                ...self::eventProblems($content, $catalog),
                ...self::placeholderProblems($content),
            ];
        } catch (ContentException $exception) {
            return [$exception->getMessage()];
        }
    }

    /**
     * Dialogue files the game reads, with their line lists, the enemies' included.
     *
     * @return array<string, list<string>>
     */
    public static function dialogue(Catalog $catalog): array
    {
        $files = self::DIALOGUE;
        foreach (array_keys($catalog->enemies()) as $enemy) {
            $files[$enemy] = self::ENEMY_LINES;
        }

        return $files;
    }

    /**
     * @param list<string> $ids
     * @return list<string>
     */
    private static function missing(ContentLoader $content, string $type, array $ids): array
    {
        $problems = [];
        foreach (array_diff($ids, $content->ids($type)) as $id) {
            $problems[] = sprintf('%s/%s.json is missing. The game reads it.', $type, $id);
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private static function dialogueProblems(ContentLoader $content, Catalog $catalog): array
    {
        $files = self::dialogue($catalog);
        $problems = self::missing($content, 'dialogue', array_keys($files));
        $present = $content->ids('dialogue');

        foreach ($files as $id => $keys) {
            if (!in_array($id, $present, true)) {
                continue;
            }
            $dialogue = $content->dialogue($id);
            foreach ($keys as $key) {
                if (!isset($dialogue['lines'][$key])) {
                    $problems[] = sprintf('dialogue/%s.json: no "%s" lines. The game reads them.', $id, $key);
                }
            }
            if (array_key_exists($id, $catalog->enemies()) && $dialogue['name_in_line'] === null) {
                $problems[] = sprintf(
                    'dialogue/%s.json: no "name_in_line". The game puts it in place of {enemy}, like "the recon scout".',
                    $id,
                );
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private static function eventProblems(ContentLoader $content, Catalog $catalog): array
    {
        $logic = $catalog->events();
        $present = $content->ids('events');
        $problems = [];

        foreach (array_diff(array_keys($logic), $present) as $id) {
            $problems[] = sprintf('events/%s.json is missing. config/events.php has this event.', $id);
        }
        foreach (array_diff($present, array_keys($logic)) as $id) {
            $problems[] = sprintf('events/%s.json: config/events.php has no event "%s", so the game would never show it.', $id, $id);
        }

        foreach ($logic as $id => $event) {
            if (!in_array($id, $present, true)) {
                continue;
            }

            $choices = $content->event($id)['choices'];

            foreach (array_diff($event->choiceIds(), array_column($choices, 'id')) as $choiceId) {
                $problems[] = sprintf('events/%s.json: no choice "%s". config/events.php has it.', $id, $choiceId);
            }
            foreach ($choices as $choice) {
                $rule = $event->choice($choice['id']);
                if ($rule === null) {
                    $problems[] = sprintf('events/%s.json: choice "%s" is not in config/events.php.', $id, $choice['id']);
                } elseif ($choice['sometimes'] !== [] && !$rule->isTwoWay()) {
                    $problems[] = sprintf(
                        'events/%s.json: choice "%s" has "sometimes" lines, but config/events.php says it always ends the same way.',
                        $id,
                        $choice['id'],
                    );
                }
            }
        }

        return $problems;
    }

    /**
     * @return list<string>
     */
    private static function placeholderProblems(ContentLoader $content): array
    {
        $texts = [];
        foreach ($content->ids('dialogue') as $id) {
            foreach ($content->dialogue($id)['lines'] as $lines) {
                foreach ($lines as $line) {
                    $texts[] = ['dialogue/' . $id . '.json', $line];
                }
            }
        }
        foreach ($content->ids('events') as $id) {
            $event = $content->event($id);
            $lines = [$event['title'], ...$event['text']];
            foreach ($event['choices'] as $choice) {
                array_push($lines, $choice['label'], ...$choice['text'], ...$choice['sometimes']);
            }
            foreach ($lines as $line) {
                $texts[] = ['events/' . $id . '.json', $line];
            }
        }

        $problems = [];
        foreach ($texts as [$file, $line]) {
            preg_match_all('/\{([^{}]*)\}/', $line, $matches);
            foreach ($matches[1] as $name) {
                if (!in_array($name, self::PLACEHOLDERS, true)) {
                    $problems[] = sprintf(
                        '%s: unknown placeholder {%s}. The game fills in only {%s}.',
                        $file,
                        $name,
                        implode('}, {', self::PLACEHOLDERS),
                    );
                }
            }
        }

        return array_values(array_unique($problems));
    }
}
