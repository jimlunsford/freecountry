<?php

declare(strict_types=1);

namespace FreeCountry\Content;

use FreeCountry\Account\Background;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\LogLine;
use FreeCountry\Game\Story\StoryBook;
use FreeCountry\Net\Moment;
use FreeCountry\Net\NetBook;
use FreeCountry\Net\NetRules;

/**
 * What the game needs from a content folder, beyond the format: the files and line lists it
 * reads, events that match the game logic in config/events.php and config/story.php, gear files
 * that match the ids in config/gear.php and config/story.php, the story path's scene cards, and the
 * radio net's files, with a list for each id in config/net.php.
 *
 * bin/content-check runs this after the format check. The deploy runs bin/content-check on the
 * private content, so content that lacks something the game reads never goes live.
 */
final class ContentContract
{
    /** Story passages the game reads. The story path's scene cards come from config/story.php. */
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
     * Dialogue files for the story's later steps, with their line lists: the loudspeaker after the
     * first boss, then the freed town's lines, Harlan's freed standing orders and the holdouts'
     * contact lines.
     */
    public const LATER_DIALOGUE = [
        'after-bakalar' => ['loudspeaker'],
        'town-freed' => ['town'],
        'orders-freed' => ['standing_orders'],
        'holdout' => ['contact'],
    ];

    /**
     * The line lists in a boss's dialogue file, beside those of its signature move. The boss's name
     * is written into each line, so the file needs "name_in_line" for the combat log's lines, but
     * its own lines get no placeholders.
     */
    public const BOSS_LINES = ['contact', 'attack', 'down', 'lose'];

    /**
     * The bounty board's dialogue file. It holds "board", "done", and a list for each job in
     * config/story.php, named by the job's id with underscores for hyphens: "russia_wins".
     */
    public const BOUNTIES = 'bounties';

    /** The line lists in the second wind's dialogue file. Its speaker is its name. */
    public const SECOND_WIND_LINES = ['card', 'earned_board', 'earned_boss', 'holding_two', 'used', 'already_used'];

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
    public const PLACEHOLDERS = [
        'enemy', 'dmg', 'heal', 'cost', 'hp', 'xp', 'supplies', 'count',
        'name', 'level', 'date', 'time', 'reason', 'rank', 'total', 'value', 'title', 'background', 'wins',
        'losses', 'days', 'version',
    ];

    /**
     * The radio net's own lines (Writing Batch 4): the write box and its button, the empty tabs, the
     * line before the first briefing, why a post was refused, and what shows in place of a post
     * that is deleted, removed or hidden. None gets a placeholder.
     */
    public const RADIO_NET = 'radio-net';

    public const RADIO_NET_LINES = [
        'write_box', 'send', 'all_empty', 'following_empty', 'before_briefing', 'too_long', 'too_fast', 'day_limit',
        'slur', 'link', 'deleted', 'removed', 'hidden',
    ];

    /** The reactions' words: a list for each reaction in config/net.php, named by its id. */
    public const REACTIONS = 'reactions';

    /**
     * The titles: for each title in config/net.php, its name in the list named by its id, and its card
     * line in the list named with _card after it (NetBook::CARD).
     */
    public const TITLES = 'titles';

    /**
     * The event posts: a list for each kind in config/net.php. The game picks one line at random and
     * fills in {name}, and {level} in a level-up's.
     */
    public const EVENT_POSTS = 'event-posts';

    /**
     * Report and block: a list for each report reason in config/net.php, then these, with what the
     * game fills in each.
     */
    public const REPORTS = 'reports';

    public const REPORT_FILLS = ['sent' => [], 'block_ask' => ['name'], 'block_done' => ['name']];

    /**
     * The rest of the radio net's files from Writing Batch 4, with what the game fills in each list.
     * Phase 5, prompts 2 and 3 show most of them: the mute and ban lines, the leaderboards, the
     * profile, Settings and About. The settings file holds a heading and a line for each section:
     * see SETTINGS_SECTIONS.
     */
    public const NET_FILLS = [
        'moderation' => ['muted' => ['date', 'time', 'reason'], 'banned' => []],
        'leaderboards' => [
            'weekly' => [],
            'weekly_about' => [],
            'fastest' => [],
            'fastest_about' => [],
            'fastest_empty' => [],
            'your_rank' => ['rank', 'total', 'value'],
        ],
        'profile' => [
            'name_title' => ['name', 'title'],
            'level_background' => ['level', 'background'],
            'enlisted' => ['date'],
            'record' => ['wins', 'losses'],
            'freed' => ['days'],
            'follow' => [],
            'following' => [],
        ],
        'about' => ['intro' => [], 'made_by' => [], 'bonumark' => [], 'contact' => [], 'version' => ['version']],
    ];

    /** The profile file: its follow button, and the same button once the player follows. */
    public const PROFILE = 'profile';

    /** About: its bonumark line also shows at the bottom of the radio net (decision 86). */
    public const ABOUT = 'about';

    /**
     * The Settings file holds, for each section, its heading in the list named with _heading after
     * the section, and its line in the list named by the section. None gets a placeholder.
     */
    public const SETTINGS = 'settings';

    public const SETTINGS_SECTIONS = ['title', 'event_posts', 'blocked', 'email_password', 'log_out', 'delete_account'];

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
                ...self::storyProblems($content, $catalog),
                ...self::missing($content, 'filters', self::FILTERS),
                ...self::dialogueProblems($content, $catalog),
                ...self::netProblems($content, $catalog->net()),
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
        foreach (self::storyFills($catalog->story()) as $id => $lists) {
            $files[$id] = array_keys($lists);
        }
        foreach (self::netFills($catalog->net()) as $id => $lists) {
            $files[$id] = array_keys($lists);
        }

        return $files;
    }

    /**
     * The radio net's dialogue files, with what the game fills in each list: the net's own lines, a
     * list for each id config/net.php gives the reactions, titles, event posts and report reasons,
     * and the rest of Writing Batch 4. Empty when there is no net.
     *
     * @return array<string, array<string, list<string>>>
     */
    public static function netFills(NetBook $net): array
    {
        if ($net->isEmpty()) {
            return [];
        }

        $files = [self::RADIO_NET => array_fill_keys(self::RADIO_NET_LINES, [])];
        foreach ($net->reactions as $id) {
            $files[self::REACTIONS][NetBook::listName($id)] = [];
        }
        foreach (array_keys($net->titles) as $id) {
            $files[self::TITLES][NetBook::listName($id)] = [];
            $files[self::TITLES][NetBook::listName($id) . NetBook::CARD] = [];
        }
        foreach ($net->eventKinds as $kind) {
            $files[self::EVENT_POSTS][$kind->lines()] = $kind->when === Moment::LevelUp ? ['name', 'level'] : ['name'];
        }
        foreach ($net->reportReasons as $id) {
            $files[self::REPORTS][NetBook::listName($id)] = [];
        }
        $files[self::REPORTS] = ($files[self::REPORTS] ?? []) + self::REPORT_FILLS;
        foreach (self::SETTINGS_SECTIONS as $section) {
            $files[self::SETTINGS][$section . '_heading'] = [];
            $files[self::SETTINGS][$section] = [];
        }

        return $files + self::NET_FILLS;
    }

    /**
     * The radio net's files hold only the lists the game reads, so a list config/net.php doesn't
     * name never sits unseen, and every list but the event posts' holds one line: the game shows it
     * as written, as a button's word, a title, a reason or a line. The event posts' lists hold the
     * lines the game picks from. Lists the files lack are reported with the other dialogue.
     *
     * @return list<string>
     */
    private static function netProblems(ContentLoader $content, NetBook $net): array
    {
        $problems = [];
        $present = $content->ids('dialogue');
        foreach (self::netFills($net) as $id => $lists) {
            if (!in_array($id, $present, true)) {
                continue;
            }
            foreach ($content->dialogue($id)['lines'] as $key => $lines) {
                if (!array_key_exists($key, $lists)) {
                    $problems[] = sprintf('dialogue/%s.json: the game reads no "%s" list, so it would never show. The lists named by ids come from config/net.php.', $id, $key);
                } elseif ($id !== self::EVENT_POSTS && count($lines) !== 1) {
                    $problems[] = sprintf('dialogue/%s.json "%s": holds %d lines. The game shows this list as written, so it holds one line.', $id, $key, count($lines));
                }
            }
        }

        return $problems;
    }

    /**
     * The net's lines that name its numbers say them: too_long the longest post, too_fast the wait
     * between two, and day_limit how many a game day, as config/balance.php has them. Run it on a
     * folder that passed problems().
     *
     * @return list<string>
     */
    public static function netNumberProblems(ContentLoader $content, NetRules $rules): array
    {
        $problems = [];
        try {
            foreach (['too_long' => ['max_length', $rules->maxLength], 'too_fast' => ['wait_seconds', $rules->waitSeconds], 'day_limit' => ['per_day', $rules->perDay]] as $list => [$key, $number]) {
                foreach ($content->dialogueLines(self::RADIO_NET, $list) as $line) {
                    if (preg_match('/(?<!\d)' . $number . '(?!\d)/', $line) !== 1) {
                        $problems[] = sprintf('dialogue/%s.json "%s": config/balance.php has net.%s at %d, so the line needs %d. It says "%s".', self::RADIO_NET, $list, $key, $number, $number, $line);
                    }
                }
            }
        } catch (ContentException $exception) {
            $problems[] = $exception->getMessage();
        }

        return $problems;
    }

    /**
     * The story path's scene card files, from config/story.php, with what each must hold: at least
     * "min" cards, or exactly "exact" when the fights a run records come after its cards, an "order"
     * when the cards end with one (and none when they don't, since the game would never show it), a
     * line for each background on the first card ("first") or on some card ("some"), and a label on
     * the last card.
     *
     * @return array<string, array{min: int, exact: int|null, order: bool, backgrounds: 'first'|'some'|null, label: bool}>
     */
    public static function storyCards(StoryBook $story): array
    {
        $files = [];
        if ($story->night !== null) {
            $files[$story->night->cards] = ['min' => $story->night->fightAfter + 1, 'exact' => null, 'order' => false, 'backgrounds' => 'first', 'label' => false];
        }
        $last = array_key_last($story->briefings);
        foreach ($story->briefings as $number => $briefing) {
            // Reaching a briefing's last card pays its drop, so a briefing has a card before it.
            $files[$briefing] = ['min' => 2, 'exact' => null, 'order' => true, 'backgrounds' => $number === $last ? 'some' : null, 'label' => false];
        }
        $first = $story->firstRun();
        foreach ($story->runs as $run) {
            // fights_after places each fight after one of the run's cards, and the boss fight after
            // the last, so the run has exactly as many cards as the boss fight's place.
            $files[$run->id] = ['min' => 1, 'exact' => $run->cards(), 'order' => false, 'backgrounds' => null, 'label' => false];
            $files[$run->wonCards()] = ['min' => 1, 'exact' => null, 'order' => $run === $first, 'backgrounds' => null, 'label' => false];
        }
        if ($story->closing !== null) {
            $files[$story->closing] = ['min' => 1, 'exact' => null, 'order' => false, 'backgrounds' => null, 'label' => true];
        }

        return $files;
    }

    /**
     * The story path's dialogue files, from config/story.php and LATER_DIALOGUE, with what the
     * game fills in each list: {enemy} in the holdouts' lines and {count} in the bounty jobs.
     * Everything else gets none.
     *
     * @return array<string, array<string, list<string>>>
     */
    private static function storyFills(StoryBook $story): array
    {
        if ($story->isEmpty()) {
            return [];
        }

        $files = [];
        foreach (self::LATER_DIALOGUE as $id => $lists) {
            $files[$id] = array_fill_keys($lists, []);
        }
        $files['holdout']['contact'] = ['enemy'];

        if ($story->night !== null) {
            $files[$story->night->lines] = array_fill_keys($story->night->lineLists(), []);
        }
        foreach ($story->runs as $run) {
            // The signature move's lists come after the boss's own, as SignatureMove::lines() names them.
            $signature = array_map(static fn (LogLine $line): string => $line->value, $run->signature->lines());
            $files[$run->boss] = array_fill_keys([...self::BOSS_LINES, ...$signature], []);
        }
        if ($story->bounties !== []) {
            $bounties = ['board' => []];
            foreach (array_keys($story->bounties) as $job) {
                $bounties[self::bountyList($job)] = ['count'];
            }
            $files[self::BOUNTIES] = $bounties + ['done' => []];
        }
        if ($story->secondWind !== null) {
            $files[$story->secondWind] = array_fill_keys(self::SECOND_WIND_LINES, []);
        }

        return $files;
    }

    /**
     * The bounty board's line list for a job: its id with underscores for hyphens.
     */
    public static function bountyList(string $job): string
    {
        return str_replace('-', '_', $job);
    }

    /**
     * A job that asks for more than one needs {count} in every line, or the board would ask for one
     * while it counts more. Checked against the counts in config/balance.php. Run it on a folder
     * that passed problems().
     *
     * @return list<string>
     */
    public static function boardProblems(ContentLoader $content, BoardRules $board): array
    {
        $problems = [];
        try {
            foreach (array_keys($board->jobs()) as $job) {
                if ($board->count($job) < 2) {
                    continue;
                }
                $list = self::bountyList($job);
                foreach ($content->dialogueLines(self::BOUNTIES, $list) as $line) {
                    if (!str_contains($line, '{count}')) {
                        $problems[] = sprintf('dialogue/%s.json "%s": the job asks for %d, so each line needs {count}. One says "%s".', self::BOUNTIES, $list, $board->count($job), $line);
                    }
                }
            }
        } catch (ContentException $exception) {
            $problems[] = $exception->getMessage();
        }

        return $problems;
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
            if ($line->isSignature()) {
                // A boss's own lines, in its file: storyFills() gives them none.
                continue;
            }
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

        return $files + self::storyFills($catalog->story()) + self::netFills($catalog->net());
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
            if ((array_key_exists($id, $catalog->enemies()) || in_array($id, self::bosses($catalog), true)) && $dialogue['name_in_line'] === null) {
                $problems[] = sprintf(
                    'dialogue/%s.json: no "name_in_line". The game puts it in place of {enemy}, like "the recon scout".',
                    $id,
                );
            }
        }

        return $problems;
    }

    /**
     * The bosses of the runs in config/story.php.
     *
     * @return list<string>
     */
    private static function bosses(Catalog $catalog): array
    {
        return array_values(array_map(static fn ($run): string => $run->boss, $catalog->story()->runs));
    }

    /**
     * Each story file of scene cards the game reads, holding what storyCards() asks of it, with a
     * line for every background wherever a card has backgrounds.
     *
     * @return list<string>
     */
    private static function storyProblems(ContentLoader $content, Catalog $catalog): array
    {
        $files = self::storyCards($catalog->story());
        $present = $content->ids('story');
        $problems = self::missing($content, 'story', array_keys($files));
        foreach (self::STORY as $id) {
            if (in_array($id, $present, true) && array_key_exists('cards', $content->get('story', $id))) {
                $problems[] = sprintf('story/%s.json: must be a passage, with "title" and "paragraphs".', $id);
            }
        }

        $backgrounds = array_map(static fn (Background $background): string => $background->value, Background::cases());
        foreach ($files as $id => $rule) {
            if (!in_array($id, $present, true)) {
                continue;
            }
            if (!array_key_exists('cards', $content->get('story', $id))) {
                $problems[] = sprintf('story/%s.json: must hold scene cards, in "cards".', $id);
                continue;
            }

            $story = $content->cards($id);
            $cards = $story['cards'];
            if ($rule['exact'] !== null && count($cards) !== $rule['exact']) {
                $problems[] = sprintf(
                    'story/%s.json: needs exactly %d cards, because config/story.php puts the run\'s last fight, the boss, after card %d, the last card. It has %d. Change fights_after there to match the cards.',
                    $id,
                    $rule['exact'],
                    $rule['exact'],
                    count($cards),
                );
            } elseif (count($cards) < $rule['min']) {
                $problems[] = sprintf('story/%s.json: needs at least %d cards. It has %d.', $id, $rule['min'], count($cards));
            }
            if ($rule['order'] && $story['order'] === null) {
                $problems[] = sprintf('story/%s.json: needs an "order", the new order the cards end with.', $id);
            }
            if (!$rule['order'] && $story['order'] !== null) {
                $problems[] = sprintf('story/%s.json: has an "order", but the game shows one only for the briefings and the first run\'s win.', $id);
            }
            if ($rule['label'] && $cards[count($cards) - 1]['label'] === null) {
                $problems[] = sprintf('story/%s.json: the last card needs a "label".', $id);
            }

            $with = array_keys(array_filter($cards, static fn (array $card): bool => $card['backgrounds'] !== []));
            if ($rule['backgrounds'] === 'first' && !in_array(0, $with, true)) {
                $problems[] = sprintf('story/%s.json: the first card needs "backgrounds", a line for each background.', $id);
            }
            if ($rule['backgrounds'] === 'some' && $with === []) {
                $problems[] = sprintf('story/%s.json: a card needs "backgrounds", a line for each background.', $id);
            }
            foreach ($with as $number) {
                $keys = array_keys($cards[$number]['backgrounds']);
                if (array_diff($backgrounds, $keys) !== [] || array_diff($keys, $backgrounds) !== []) {
                    $problems[] = sprintf(
                        'story/%s.json card %d: "backgrounds" needs a line for each background, %s, and no other.',
                        $id,
                        $number + 1,
                        implode(', ', $backgrounds),
                    );
                }
            }
        }

        return $problems;
    }

    /**
     * One event file for each event in config/events.php and each story event in config/story.php,
     * with the same choices, and no event file the game would never show. A story event has an
     * "intel" line, and a patrol event has none.
     *
     * @return list<string>
     */
    private static function eventProblems(ContentLoader $content, Catalog $catalog): array
    {
        $story = $catalog->story()->events;
        $logic = $catalog->events() + $story;
        $present = $content->ids('events');
        $problems = [];

        foreach (array_diff(array_keys($logic), $present) as $id) {
            $problems[] = sprintf('events/%s.json is missing. %s has this event.', $id, self::eventFile($id, $story));
        }
        foreach (array_diff($present, array_keys($logic)) as $id) {
            $problems[] = sprintf('events/%s.json: config/events.php and config/story.php have no event "%s", so the game would never show it.', $id, $id);
        }

        foreach ($logic as $id => $event) {
            if (!in_array($id, $present, true)) {
                continue;
            }

            $file = self::eventFile($id, $story);
            $words = $content->event($id);
            $choices = $words['choices'];

            if (isset($story[$id]) && $words['intel'] === null) {
                $problems[] = sprintf('events/%s.json: a story event needs "intel", the line that ends every result.', $id);
            }
            if (!isset($story[$id]) && $words['intel'] !== null) {
                $problems[] = sprintf('events/%s.json: has "intel", but only story events show it.', $id);
            }

            foreach (array_diff($event->choiceIds(), array_column($choices, 'id')) as $choiceId) {
                $problems[] = sprintf('events/%s.json: no choice "%s". %s has it.', $id, $choiceId, $file);
            }
            foreach ($choices as $choice) {
                $rule = $event->choice($choice['id']);
                if ($rule === null) {
                    $problems[] = sprintf('events/%s.json: choice "%s" is not in %s.', $id, $choice['id'], $file);
                } elseif ($choice['sometimes'] !== [] && !$rule->isTwoWay()) {
                    $problems[] = sprintf(
                        'events/%s.json: choice "%s" has "sometimes" lines, but %s says it always ends the same way.',
                        $id,
                        $choice['id'],
                        $file,
                    );
                }
            }
        }

        return $problems;
    }

    /**
     * @param array<string, mixed> $story
     */
    private static function eventFile(string $id, array $story): string
    {
        return 'config/' . (isset($story[$id]) ? Catalog::STORY_FILE : Catalog::EVENTS_FILE);
    }

    /**
     * The gear files the game reads, by file, with their item ids in order: one for each key in
     * config/gear.php, and gear/boss-gear.json for the boss gear in config/story.php.
     *
     * @return array<string, list<string>>
     */
    public static function gear(Catalog $catalog): array
    {
        $files = $catalog->gear();
        $bossGear = array_keys($catalog->story()->bossGear);
        if ($bossGear !== []) {
            $files[StoryBook::BOSS_GEAR_FILE] = $bossGear;
        }

        return $files;
    }

    /**
     * One gear file for each key in config/gear.php, and one for the boss gear in config/story.php,
     * holding the same item ids in the same order, and no gear file the game would never show.
     *
     * @return list<string>
     */
    private static function gearProblems(ContentLoader $content, Catalog $catalog): array
    {
        $logic = self::gear($catalog);
        $present = $content->ids('gear');
        $problems = [];

        foreach (array_diff(array_keys($logic), $present) as $id) {
            $problems[] = sprintf('gear/%s.json is missing. %s has it.', $id, self::gearFile($id));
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
                    'gear/%s.json: the items must be %s, in that order, as in %s. They are %s.',
                    $id,
                    implode(', ', $items),
                    self::gearFile($id),
                    implode(', ', $ids),
                );
            }
        }

        return $problems;
    }

    private static function gearFile(string $id): string
    {
        return 'config/' . ($id === StoryBook::BOSS_GEAR_FILE ? Catalog::STORY_FILE : Catalog::GEAR_FILE);
    }

    /**
     * Placeholders the game doesn't know, and known ones in a list the game doesn't fill them in.
     * Story cards, event text, intel and gear get none.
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
        foreach ($content->ids('story') as $id) {
            $story = $content->get('story', $id);
            $lines = [];
            if (array_key_exists('cards', $story)) {
                $cards = $content->cards($id);
                foreach ($cards['cards'] as $card) {
                    array_push($lines, ...$card['paragraphs'], ...array_values($card['backgrounds']));
                    if ($card['label'] !== null) {
                        $lines[] = $card['label'];
                    }
                }
                if ($cards['order'] !== null) {
                    $lines[] = $cards['order'];
                }
            } else {
                $passage = $content->story($id);
                $lines = [$passage['title'], ...$passage['paragraphs']];
            }
            foreach ($lines as $line) {
                array_push($problems, ...self::lineProblems('story/' . $id . '.json', $line, []));
            }
        }
        foreach ($content->ids('events') as $id) {
            $event = $content->event($id);
            $lines = [$event['title'], ...$event['text']];
            foreach ($event['choices'] as $choice) {
                array_push($lines, $choice['label'], ...$choice['text'], ...$choice['sometimes']);
            }
            if ($event['intel'] !== null) {
                $lines[] = $event['intel'];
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
