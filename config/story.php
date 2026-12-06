<?php

declare(strict_types=1);

/**
 * The story path, by id. Game logic only: no story text. The words live in the content folder,
 * under the same ids, and bin/content-check checks that the two name the same files and lists.
 * The numbers (each briefing's level and supply drop, the story share) are in the story section
 * of config/balance.php.
 *
 * The path runs in this order, each step waiting for the one before (decision 54):
 *
 *   invasion night, set 1, briefing 1, set 2, briefing 2, set 3, briefing 3, set 4, briefing 4
 *   (which opens Bakalar), the Bakalar win, set 5, City Hall.
 *
 * events          The story events, by id, written like config/events.php: each choice has one
 *                 result, "always", or two, "usually" and then "sometimes", and each result is a
 *                 list of effects. A story event takes the place of a normal event on patrol, and
 *                 its words live in events/<id>.json, with an "intel" line that ends every result.
 * sets            The sets of story events, in order. Every event is in one set. Set 1 opens after
 *                 invasion night, each set after it once the briefing before it is had, and the
 *                 last set once Bakalar is beaten. There is one set more than there are briefings.
 * invasion_night  The first screens a player sees: the scene cards in story/<cards>.json, with
 *                 the guided fight after card number fight_after. The fight is against the enemy
 *                 named here. Its lines are in dialogue/<lines>.json: "contact", then one list
 *                 for each step, named by the keys of steps, then "win". Each step asks for the
 *                 move it names, in order, one a round.
 * briefings       Harlan's briefings, in order: scene cards in story/<id>.json that end with a new
 *                 order. Briefing k waits for set k.
 * runs            The boss runs, in order, by id: two guards by enemy id, then the boss, where the
 *                 three fights come among the run's cards, the boss's signature move, and the boss
 *                 gear a win gives. Each run's cards are in story/<id>.json, shown one a screen. The
 *                 fights come in order: fights_after gives, for each, the number of the card it
 *                 follows. The boss fight follows the last card, and two fights may follow the same
 *                 card, one after the other. bin/content-check checks the numbers against the cards.
 *                 The win's cards are in story/<id>-won.json and the boss's lines in
 *                 dialogue/<boss>.json. A boss isn't in config/enemies.php: its numbers are its own,
 *                 in the bosses section of config/balance.php, with the signature move's.
 * boss_gear       The boss gear, by id, with its slot. The names are in gear/boss-gear.json and the
 *                 numbers in the gear section of config/balance.php, under boss.
 * closing         The closing card after City Hall, story/<closing>.json. Its label shows on the
 *                 freed town as a button that's off.
 * bounties        The jobs on the safehouse board, by id (decision 52), each with its kind and what it
 *                 counts. Their lines are in dialogue/bounties.json, under the id with underscores for
 *                 hyphens. Each job's count and pay are in the bounties section of config/balance.php.
 *                 A job counts, for the game day, one of these kinds:
 *                   wins     Wins. "role" keeps only wins over that role, and "sides" only wins over
 *                            those factions. "without" keeps only wins in fights where the player never
 *                            used that move: "bandage" for a Bandage, "fall-back" for a try at Fall back.
 *                   hits     Hits landed with the "setup" named: "aimed" or "steady".
 *                   events   Patrols that end as an event, not a fight. Story events count.
 *                   stash    Supplies stashed. Supplies taken out of the stash count against it.
 *                 A fight that comes from an event counts like any fight. The guided fight of invasion
 *                 night never counts.
 * second_wind     The second wind's dialogue file (decision 53).
 */

return [
    'events' => [
        'story-1' => [
            'first' => ['always' => []],
            'second' => ['usually' => [], 'sometimes' => ['fight' => 'recon-scout']],
        ],
        'story-2' => [
            'first' => ['always' => ['gain_supplies' => 'small']],
            'second' => ['always' => []],
        ],
        'story-3' => [
            'first' => ['always' => ['fight' => 'halcon']],
            'second' => ['usually' => [], 'sometimes' => ['fight' => 'sicario']],
        ],
        'story-4' => [
            'first' => ['usually' => ['gain_supplies' => 'medium'], 'sometimes' => ['fight' => 'motor-rifleman']],
            'second' => ['always' => []],
        ],
        'story-5' => [
            'first' => ['usually' => [], 'sometimes' => ['fight' => 'enforcer']],
            'second' => ['always' => []],
        ],
        'story-6' => [
            'first' => ['usually' => [], 'sometimes' => ['fight' => 'dog-team']],
            'second' => ['always' => []],
        ],
        'story-7' => [
            'first' => ['usually' => [], 'sometimes' => ['fight' => 'motor-rifleman']],
            'second' => ['always' => ['gain_supplies' => 'small']],
        ],
        'story-8' => [
            'first' => ['always' => ['fight' => 'insurgent-rifleman']],
            'second' => ['usually' => [], 'sometimes' => ['fight' => 'smuggler']],
        ],
        'story-9' => [
            'first' => ['usually' => [], 'sometimes' => ['lose_health' => 'small']],
            'second' => ['always' => []],
        ],
        'story-10' => [
            'first' => ['always' => ['fight' => 'drone-operator']],
            'second' => ['usually' => [], 'sometimes' => ['fight' => 'pathfinder']],
        ],
        'story-11' => [
            'first' => ['always' => []],
            'second' => ['always' => ['lose_supplies' => 'small']],
        ],
        'story-12' => [
            'first' => ['always' => ['fight' => 'monstruo-crew']],
            'second' => ['usually' => [], 'sometimes' => ['fight' => 'halcon']],
        ],
        'story-13' => [
            'first' => ['usually' => ['lose_health' => 'small'], 'sometimes' => ['fight' => 'motor-rifleman']],
            'second' => ['always' => []],
        ],
        'story-14' => [
            'first' => ['always' => ['fight' => 'vdv-paratrooper']],
            'second' => ['always' => []],
        ],
        'story-15' => [
            'first' => ['always' => ['lose_supplies' => 'small']],
            'second' => ['always' => []],
        ],
    ],

    'sets' => [
        'set-1' => ['story-1', 'story-2', 'story-3'],
        'set-2' => ['story-4', 'story-5', 'story-6'],
        'set-3' => ['story-7', 'story-8', 'story-9'],
        'set-4' => ['story-10', 'story-11', 'story-12'],
        'set-5' => ['story-13', 'story-14', 'story-15'],
    ],

    'invasion_night' => [
        'cards' => 'invasion-night',
        'fight_after' => 3,
        'enemy' => 'recon-scout',
        'lines' => 'invasion-night',
        'steps' => [
            'attack' => 'attack',
            'take_cover' => 'take-cover',
            'bandage' => 'bandage',
            'aim' => 'aim',
            'finish' => 'attack',
        ],
    ],

    'briefings' => ['briefing-1', 'briefing-2', 'briefing-3', 'briefing-4'],

    'runs' => [
        'bakalar' => [
            'guards' => ['dog-team', 'vdv-paratrooper'],
            'boss' => 'bakalar-boss',
            'fights_after' => [2, 4, 4],
            'signature' => 'warned-strike',
            'gear' => 'bakalar-weapon',
        ],
        'city-hall' => [
            'guards' => ['enforcer', 'vdv-paratrooper'],
            'boss' => 'city-hall-boss',
            'fights_after' => [2, 4, 4],
            'signature' => 'extra-guard',
            'gear' => 'city-hall-armor',
        ],
    ],

    'boss_gear' => [
        'bakalar-weapon' => 'weapon',
        'city-hall-armor' => 'armor',
    ],

    'closing' => 'closing',

    'bounties' => [
        'riflemen' => ['kind' => 'wins', 'role' => 'rifleman'],
        'scouts' => ['kind' => 'wins', 'role' => 'scout'],
        'russia-wins' => ['kind' => 'wins', 'sides' => ['russia']],
        'corredor-wins' => ['kind' => 'wins', 'sides' => ['el-corredor']],
        'wins' => ['kind' => 'wins'],
        'events' => ['kind' => 'events'],
        'no-bandage' => ['kind' => 'wins', 'without' => 'bandage'],
        'aimed-shot' => ['kind' => 'hits', 'setup' => 'aimed'],
        'steady-shot' => ['kind' => 'hits', 'setup' => 'steady'],
        'no-fall-back' => ['kind' => 'wins', 'without' => 'fall-back'],
        'stash' => ['kind' => 'stash'],
        'other-wins' => ['kind' => 'wins', 'sides' => ['china', 'north-korea', 'iran-cells', 'la-llave']],
    ],

    'second_wind' => 'second-wind',
];
