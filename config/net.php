<?php

declare(strict_types=1);

/**
 * The radio net, by id. Game logic only: no words. The words live in the content folder, in the
 * dialogue files named below, in lists named by these ids with underscores for hyphens, and
 * bin/content-check checks that the two name the same lists. The net's numbers are in the net
 * section of config/balance.php.
 *
 * reactions       The reactions, in the order every post and reply shows them (decisions 71 and 81).
 *                 Their words are in dialogue/reactions.json, a list for each.
 * titles          The titles a player earns at story milestones (decision 72), built per town. Each
 *                 holds its town, then what earns it: "when" is "won" for winning the run that "run"
 *                 names, by its id in config/story.php, or "freed" for freeing the title's town. Each
 *                 new town adds its own. The names and card lines are in dialogue/titles.json: a list
 *                 named by the id, and one named with _card after it. Phase 5, prompt 2 shows them.
 * event_posts     What the game posts on the net for the player, by kind. "when" is "level-up" for a
 *                 win that crosses a level mark, or "won" for winning the run that "run" names. The
 *                 last run's win frees Columbus, so its post is one post for both. The lines are in
 *                 dialogue/event-posts.json, a list for each, and the game picks one at random.
 * report_reasons  The reasons a report gives, in the order the report button shows them. Their words
 *                 are in dialogue/reports.json, a list for each. Phase 5, prompt 3 shows them.
 * link_domains    The top-level domains the link filter knows (decision 79): a word, a dot and one of
 *                 these reads as a web address. Lowercase, without the dot. Domains that are common
 *                 English words, like "it", "is", "me" and "be", are left out, so a missed space after
 *                 a full stop doesn't read as a link.
 */

return [
    'reactions' => ['ack', 'cheer', 'support'],

    'titles' => [
        'bakalar' => ['town' => 'columbus', 'when' => 'won', 'run' => 'bakalar'],
        'city-hall' => ['town' => 'columbus', 'when' => 'won', 'run' => 'city-hall'],
        'columbus' => ['town' => 'columbus', 'when' => 'freed'],
    ],

    'event_posts' => [
        'level-up' => ['when' => 'level-up'],
        'bakalar-beaten' => ['when' => 'won', 'run' => 'bakalar'],
        'columbus-freed' => ['when' => 'won', 'run' => 'city-hall'],
    ],

    'report_reasons' => ['hate', 'harassment', 'sexual', 'personal-info', 'spam', 'other'],

    'link_domains' => [
        'com', 'net', 'org', 'edu', 'gov', 'mil', 'int', 'info', 'biz', 'io', 'co', 'ly', 'gg', 'tv', 'ai',
        'app', 'dev', 'xyz', 'uk', 'ca', 'de', 'fr', 'ru', 'cn', 'jp', 'au', 'nl', 'eu',
    ],
];
