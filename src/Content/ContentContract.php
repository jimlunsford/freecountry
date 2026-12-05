<?php

declare(strict_types=1);

namespace FreeCountry\Content;

use FreeCountry\Account\Background;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\LogLine;

/**
 * What the game needs from a content folder, beyond the format: the files and line lists it
 * reads, events that match the game logic in config/events.php, and gear files that match the
 * ids in config/gear.php.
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
     * config/enemies.php also needs a dialogue file, with ENEMY_LINES, and backgrounds.json holds
     * two lists for each background: see BACKGROUNDS.
     */
    public const DIALOGUE = [
        'starikov' => ['loudspeaker'],
        'harlan' => ['standing_orders'],
        'combat-log' => [
            'attack_hit', 'attack_miss', 'aim', 'aimed_shot_hit', 'aimed_shot_miss', 'take_cover', 'cover_hit',
            'bandage', 'bandage_empty', 'fall_back', 'fall_back_caught', 'enemy_miss', 'fight_it_out',
            'low_health', 'win', 'lose', 'cop_first',
        ],
        'after-the-fight' => ['win', 'lose', 'out_until_reset', 'fell_back'],
        'aid-station' => [
            'walk_in', 'hurt', 'healed', 'not_enough_supplies', 'full_health', 'out_until_reset', 'after_reset',
            'patrol_open', 'partial_heal',
        ],
        'safehouse' => ['walk_in'],
        'level-up' => ['banner'],
        'dutch' => [
            'walk_in', 'walk_in_mechanic', 'buy', 'sell', 'cant_afford', 'level_locked', 'pack_full', 'new_stock',
        ],
    ];

    /**
     * The dialogue file with the background cards shown at sign-up. For each background it holds
     * a list named by the background's id, the card, and one named with _bonus after it, the
     * bonus in plain words: "mechanic" and "mechanic_bonus".
     */
    public const BACKGROUNDS = 'backgrounds';

    /**
     * The line lists in each enemy's dialogue file. The speaker is the enemy's shown name, and
     * the file also needs "name_in_line", the name for use inside a line.
     */
    public const ENEMY_LINES = ['card', 'contact', 'attack', 'down'];

    /** The only placeholders the game fills in, written in braces: {dmg}. */
    public const PLACEHOLDERS = ['enemy', 'dmg', 'heal', 'cost', 'hp', 'xp', 'supplies'];

    /** What the game fills in the result headlines. Only a win has XP and supplies to show. */
    public const AFTER_THE_FIGHT_FILLS = [
        'win' => ['enemy', 'xp', 'supplies'],
        'lose' => ['enemy'],
        'out_until_reset' => ['enemy'],
        'fell_back' => ['enemy'],
    ];

    /** What the game fills in an enemy's card line. */
    public const CARD_FILLS = ['enemy'];

    /**
     * What the game fills in the aid station's lines. Only the heal has numbers to show: the
     * supplies it cost and the health it restored.
     */
    public const AID_STATION_FILLS = [
        'walk_in' => [],
        'hurt' => [],
        'healed' => ['cost', 'heal'],
        'not_enough_supplies' => [],
        'full_health' => [],
        'out_until_reset' => [],
        'after_reset' => [],
        'patrol_open' => [],
        'partial_heal' => ['heal', 'cost'],
    ];

    /**
     * What the game fills in Dutch's lines: {cost} is a price, {supplies} is what Dutch pays.
     * The shop shows every list (ShopController::LINES).
     */
    public const DUTCH_FILLS = [
        'walk_in' => [],
        'walk_in_mechanic' => [],
        'buy' => ['cost'],
        'sell' => ['supplies'],
        'cant_afford' => ['cost'],
        'level_locked' => [],
        'pack_full' => [],
        'new_stock' => [],
    ];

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
                ...self::gearProblems($content, $catalog),
                ...self::placeholderProblems($content, $catalog),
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
        $files[self::BACKGROUNDS] = array_keys(self::backgroundFills());
        foreach (array_keys($catalog->enemies()) as $enemy) {
            $files[$enemy] = self::ENEMY_LINES;
        }

        return $files;
    }

    /**
     * The two lists for each background, the card and the bonus. Neither gets a placeholder.
     *
     * @return array<string, list<string>>
     */
    private static function backgroundFills(): array
    {
        $lists = [];
        foreach (Background::cases() as $background) {
            $lists[$background->value] = [];
            $lists[$background->value . '_bonus'] = [];
        }

        return $lists;
    }

    /**
     * The placeholders the game fills in each line list it shows, by dialogue file. A placeholder
     * a list doesn't get would show to players as written, braces and all, so the check refuses
     * it. The town's lines get none. A list not named here is checked only against PLACEHOLDERS.
     *
     * @return array<string, array<string, list<string>>> File id, then list, then placeholders.
     */
    public static function fills(Catalog $catalog): array
    {
        $combatLog = [];
        $enemy = ['card' => self::CARD_FILLS];
        foreach (LogLine::cases() as $line) {
            if ($line->isEnemys()) {
                $enemy[$line->value] = $line->fills();
            } else {
                $combatLog[$line->value] = $line->fills();
            }
        }

        $files = [
            'starikov' => ['loudspeaker' => []],
            'harlan' => ['standing_orders' => []],
            LogLine::COMBAT_LOG => $combatLog,
            'after-the-fight' => self::AFTER_THE_FIGHT_FILLS,
            'aid-station' => self::AID_STATION_FILLS,
            'safehouse' => ['walk_in' => []],
            'level-up' => ['banner' => []],
            'dutch' => self::DUTCH_FILLS,
            self::BACKGROUNDS => self::backgroundFills(),
        ];
        foreach (array_keys($catalog->enemies()) as $id) {
            $files[$id] = $enemy;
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
     * One gear file for each key in config/gear.php, holding the same item ids in the same order,
     * and no gear file the game would never show.
     *
     * @return list<string>
     */
    private static function gearProblems(ContentLoader $content, Catalog $catalog): array
    {
        $logic = $catalog->gear();
        $present = $content->ids('gear');
        $problems = [];

        foreach (array_diff(array_keys($logic), $present) as $id) {
            $problems[] = sprintf('gear/%s.json is missing. config/gear.php has it.', $id);
        }
        foreach (array_diff($present, array_keys($logic)) as $id) {
            $problems[] = sprintf('gear/%s.json: config/gear.php has no "%s", so the game would never show it.', $id, $id);
        }

        foreach ($logic as $id => $items) {
            if (!in_array($id, $present, true)) {
                continue;
            }
            $ids = array_column($content->gear($id)['items'], 'id');
            if ($ids !== $items) {
                $problems[] = sprintf(
                    'gear/%s.json: the items must be %s, in that order, as in config/gear.php. They are %s.',
                    $id,
                    implode(', ', $items),
                    implode(', ', $ids),
                );
            }
        }

        return $problems;
    }

    /**
     * Placeholders the game doesn't know, and known ones in a list the game doesn't fill them in.
     * Event text and gear get none.
     *
     * @return list<string>
     */
    private static function placeholderProblems(ContentLoader $content, Catalog $catalog): array
    {
        $fills = self::fills($catalog);
        $problems = [];
        foreach ($content->ids('dialogue') as $id) {
            foreach ($content->dialogue($id)['lines'] as $key => $lines) {
                foreach ($lines as $line) {
                    array_push($problems, ...self::lineProblems(sprintf('dialogue/%s.json "%s"', $id, $key), $line, $fills[$id][$key] ?? null));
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
                array_push($problems, ...self::lineProblems('events/' . $id . '.json', $line, []));
            }
        }
        foreach ($content->ids('gear') as $id) {
            foreach ($content->gear($id)['items'] as $item) {
                foreach ([$item['name'], $item['card']] as $line) {
                    array_push($problems, ...self::lineProblems('gear/' . $id . '.json', $line, []));
                }
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * @param list<string>|null $fills What the game fills in this line, or null to check only
     *     that each placeholder is one the game knows.
     * @return list<string>
     */
    private static function lineProblems(string $where, string $line, ?array $fills): array
    {
        preg_match_all('/\{([^{}]*)\}/', $line, $matches);

        $problems = [];
        foreach ($matches[1] as $name) {
            if (!in_array($name, self::PLACEHOLDERS, true)) {
                $problems[] = sprintf(
                    '%s: unknown placeholder {%s}. The game fills in only {%s}.',
                    $where,
                    $name,
                    implode('}, {', self::PLACEHOLDERS),
                );
            } elseif ($fills !== null && !in_array($name, $fills, true)) {
                $problems[] = $fills === []
                    ? sprintf('%s: {%s} would show as written. The game fills in no placeholders here.', $where, $name)
                    : sprintf('%s: {%s} would show as written. The game fills in only {%s} here.', $where, $name, implode('}, {', $fills));
            }
        }

        return $problems;
    }
}
