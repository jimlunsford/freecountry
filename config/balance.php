<?php

declare(strict_types=1);

/**
 * The balance file. Every game number lives here and nowhere else.
 *
 * Code reads these by name, for example $balance->int('patrol.per_day').
 * Change a number here and the whole game follows. Never hard-code a game number in code.
 *
 * The balance pass in Phase 2, prompt 3, checked every number the simulators play against the
 * Phase 2 targets and kept them. Phase 3, prompt 1 added levels, the gear budget, enemy growth and
 * the background bonuses, and tuned them to the Phase 3 targets. Phase 3, prompt 2 added drops,
 * the pack, kit and the faction mix. docs/decisions.md has the targets and the results. After
 * changing a number, run bin/simulate. "Starter" still marks the first guesses no target checks:
 * Aim, Take cover, Fall back, the starting supplies and the kit grades.
 * Use the 24-hour clock for times, written as four digits: "0400", not "4 a.m.".
 */

return [
    'clock' => [
        // The game's time zone. Every time a player sees is in this zone.
        'timezone' => 'America/New_York',
        // When the new game day starts, in game time. Patrols refill, health goes to full and
        // the out-until-0400 lock lifts.
        'daily_reset' => '0400',
    ],

    'patrol' => [
        // Patrols a player can run each game day. Fifteen keeps a day of play to 10 to 15 minutes.
        'per_day' => 15,
        // The three risks a player picks from. For each one:
        //   event_percent  The chance, in percent, that a patrol is an event instead of a fight.
        //   pay_percent    What a win pays in supplies, in percent of the enemy's supplies below.
        //                  Supplies found in events are paid the same way. Losses are never scaled.
        //   xp_percent     What a win pays in XP, in percent of the enemy's XP below. Quiet's is a
        //                  little over half, so a Quiet day earns about half a Patrol day's XP.
        //   roles          How often each enemy role shows up, by weight. A weight of 0
        //                  means never. The weights don't need to add up to 100.
        'risks' => [
            // Safer and pays half: mostly scouts.
            'quiet' => [
                'event_percent' => 25,
                'pay_percent' => 50,
                'xp_percent' => 60,
                'roles' => ['scout' => 55, 'rifleman' => 25, 'specialist' => 15, 'heavy' => 5],
            ],
            // The middle: riflemen and specialists most.
            'patrol' => [
                'event_percent' => 20,
                'pay_percent' => 100,
                'xp_percent' => 100,
                'roles' => ['scout' => 22, 'rifleman' => 36, 'specialist' => 28, 'heavy' => 14],
            ],
            // Harder and pays double: mostly heavies.
            'hunt' => [
                'event_percent' => 15,
                'pay_percent' => 200,
                'xp_percent' => 200,
                'roles' => ['scout' => 5, 'rifleman' => 15, 'specialist' => 30, 'heavy' => 50],
            ],
        ],
        // Which side a patrol's fight is with, by weight. Russia and El Corredor hold Columbus: two
        // thirds of fights, a third each. The other four share the last third evenly, a twelfth
        // each, so each turns up about once a day on Patrol. Every side has one enemy of each role,
        // so the mix changes who a player fights, never how hard.
        'factions' => [
            'russia' => 4,
            'el-corredor' => 4,
            'china' => 1,
            'north-korea' => 1,
            'iran-cells' => 1,
            'la-llave' => 1,
        ],
    ],

    'player' => [
        // Full health at level 1. Each level adds levels.health, and the farmer gets a little more.
        // Everyone is back to full at the daily reset.
        'max_health' => 100,
        // The highest level a player can reach. This is the cap for chapter one.
        // It rises with each chapter. Past it, XP keeps counting.
        'max_level' => 10,
        // The player's Attack and Defense with no gear, at level 1. Levels and gear add to them.
        // With tier 1 gear (gear.tiers below) a level 1 player has Phase 2's 12 and 6.
        'attack' => 5,
        'defense' => 3,
    ],

    'levels' => [
        // The XP a player needs to reach each level, from level 1 to player.max_level. A fast
        // start, then a slower finish: a careful Patrol player reaches level 2 on day one, level 4
        // in the first week and level 10 around day 25. bin/simulate has the career pace.
        'xp' => [
            1 => 0,
            2 => 100,
            3 => 400,
            4 => 1000,
            5 => 1600,
            6 => 2200,
            7 => 2850,
            8 => 3500,
            9 => 4150,
            10 => 4800,
        ],
        // What each level above 1 adds. Full health rises, and current health rises by the same
        // amount: a level-up is not a full heal.
        'health' => 10,
        'attack' => 1,
        'defense' => 1,
    ],

    'gear' => [
        // config/gear.php gives every item its slot and its tier or grade. Its level and numbers
        // come from here.
        // The gear budget: Dutch's weapon and armor at each of the five tiers. A tier comes in at
        // its level: Dutch gets a new weapon and armor every 2 levels. attack is what the weapon
        // adds to Attack, and defense what the armor adds to Defense. Tier 5 together adds 18,
        // the same Attack and Defense the levels from 1 to 10 add. Each tier adds 1 Attack and
        // 1 Defense to the one before, and enemy_growth takes bigger Attack steps at the tier
        // levels to match. The targets assume a player wears Dutch's tier for their level.
        'tiers' => [
            1 => ['level' => 1, 'attack' => 7, 'defense' => 3],
            2 => ['level' => 3, 'attack' => 8, 'defense' => 4],
            3 => ['level' => 5, 'attack' => 9, 'defense' => 5],
            4 => ['level' => 7, 'attack' => 10, 'defense' => 6],
            5 => ['level' => 9, 'attack' => 11, 'defense' => 7],
        ],
        // A drop is a little better than Dutch's piece at its tier: a weapon adds this much more
        // Attack, and armor this much more Defense.
        'drop_bonus' => 1,
        // How often a win drops gear, at each risk: one win in this many. 0 never drops. About one
        // drop a tier on Patrol, one every five days or so, about three a tier on Hunt, and almost
        // none on Quiet. bin/simulate has the pace.
        'drop_one_in' => [
            'quiet' => 500,
            'patrol' => 55,
            'hunt' => 7,
        ],
        // How many items the pack holds, besides what the player wears.
        'pack_size' => 10,
        // Kit: each kind's grades, lowest first. level is the level a player needs to wear the
        // grade. Three grades come in at levels 1, 5 and 9, two at levels 3 and 7, so every gear
        // level is a tier's level. The other number is what the grade adds to its move:
        //   scope       aim_damage_percent    to an aimed shot's extra damage (combat.aim_damage_percent)
        //   trauma-kit  bandage_heal_percent  to a Bandage's heal, in percent of full health
        //   insert      cover_defense         to the Defense Take cover adds (combat.cover_defense)
        //   radio       event_percent         to every risk's event chance, in percent
        // At levels 1, 5 and 10, a scope's grades take about 2, 4 and 6 points off a careful Patrol
        // player's days lost, and a trauma kit's about 1, 4 and 5: a grade 2 is worth about a drop.
        // The careful player never takes cover, so the insert changes nothing for them, and the
        // radio trades a little XP for a little safety. bin/simulate gear has the tables. Phase 3,
        // prompt 3's balance pass prices kit and decides whether the targets assume it.
        'kit' => [
            'scope' => [
                1 => ['level' => 1, 'aim_damage_percent' => 50],
                2 => ['level' => 5, 'aim_damage_percent' => 75],
                3 => ['level' => 9, 'aim_damage_percent' => 90],
            ],
            'trauma-kit' => [
                1 => ['level' => 1, 'bandage_heal_percent' => 1],
                2 => ['level' => 5, 'bandage_heal_percent' => 2],
                3 => ['level' => 9, 'bandage_heal_percent' => 3],
            ],
            'insert' => [
                1 => ['level' => 3, 'cover_defense' => 5],
                2 => ['level' => 7, 'cover_defense' => 10],
            ],
            'radio' => [
                1 => ['level' => 1, 'event_percent' => 5],
                2 => ['level' => 5, 'event_percent' => 10],
                3 => ['level' => 9, 'event_percent' => 15],
            ],
        ],
    ],

    'backgrounds' => [
        // Each background's small bonus. None should be the obvious pick: bin/simulate checks
        // days lost, XP and supplies for each one. The fight bonuses are the smallest because a
        // fight edge cuts days lost fast: 10 percent would cut them by about 2 in 5.
        // Mechanic: better trades with Dutch, this many percent. Recorded now; Phase 3, prompt 3
        // wires it into Dutch's prices.
        'mechanic' => ['trade_percent' => 10],
        // Nurse: the aid station heals this many percent more for the same supplies.
        'nurse' => ['heal_percent' => 20],
        // Hunter: this many percent more supplies from every win.
        'hunter' => ['supplies_percent' => 10],
        // Cop: sees trouble first (decision 43). In this many percent of fights, patrol fights and
        // fights from events alike, the cop moves first: the enemy doesn't act in round one,
        // whatever the cop's move. It's rolled when the fight starts and stored with it. About 1
        // fight in 7: at 1 in 4 the cop lost the fewest days of any background by a clear margin.
        'cop' => ['first_move_percent' => 15],
        // Veteran: hits do this many percent more damage.
        'veteran' => ['damage_percent' => 2],
        // Farmer: this many percent more full health, at every level.
        'farmer' => ['health_percent' => 2],
        // Firefighter: hits on them do this many percent less damage.
        'firefighter' => ['damage_taken_percent' => 2],
    ],

    'combat' => [
        // docs/decisions.md has these formulas in plain words.
        // The chance to hit, in percent, when Attack equals Defense.
        'hit_percent' => 75,
        // Each point of Attack above the target's Defense adds this much to the chance to
        // hit, and each point below takes it off.
        'hit_per_point' => 2,
        // The chance to hit never goes below or above these, so every shot can hit or miss.
        'min_hit_percent' => 40,
        'max_hit_percent' => 95,
        // A hit's damage swings up to this many percent either way, at random.
        'damage_spread_percent' => 25,
        // How Defense soaks up a hit: the share that gets through is armor / (armor + Defense).
        'armor' => 20,
        // Starter. Aim: the next Attack gets this much added to its chance to hit and does this many
        // percent more damage. The bonus is lost if the next move isn't Attack.
        'aim_hit_bonus' => 30,
        'aim_damage_percent' => 50,
        // Starter. Take cover: Defense added against the enemy's answer that round.
        'cover_defense' => 10,
        // Bandage: health back, in percent of full health, so it keeps pace with level, and its
        // cost in carried supplies, which stays put because a win's supplies do. With fewer
        // supplies carried, it heals nothing and the enemy still gets its turn.
        'bandage_heal_percent' => 15,
        'bandage_cost' => 20,
        // Starter. Fall back: the chance, in percent, to get away. A failure gives the enemy a hit
        // that can't miss.
        'fall_back_percent' => 60,
        // The low-health line shows when health drops under this percent of full health.
        'low_health_percent' => 30,
    ],

    'enemies' => [
        // Each role's numbers against a level 1 player. Every enemy of a role uses them: roles
        // differ only in their numbers. XP and supplies are what a win pays on Patrol, at every
        // level. Quiet and Hunt scale them by their xp_percent and pay_percent.
        'scout' => ['health' => 24, 'attack' => 8, 'defense' => 2, 'xp' => 10, 'supplies' => 30],
        'rifleman' => ['health' => 30, 'attack' => 13, 'defense' => 3, 'xp' => 15, 'supplies' => 45],
        'specialist' => ['health' => 32, 'attack' => 15, 'defense' => 4, 'xp' => 20, 'supplies' => 55],
        'heavy' => ['health' => 36, 'attack' => 20, 'defense' => 5, 'xp' => 30, 'supplies' => 70],
    ],

    'enemy_growth' => [
        // Enemies grow with the player's level. Against a player of each level, every enemy has
        // that level's percent of its level 1 health and Attack (enemies above), rounded to the
        // nearest whole number, halves up. Defense, XP and supplies stay. One table serves every
        // role. It runs from level 2 to player.max_level, and no number is below the level
        // before's. bin/simulate shows each role's numbers at each level.
        // The player's health and Defense multiply each other, so they get tougher faster with
        // each level, and enemy Attack has to climb faster too: to about 2.85 times by level 10.
        // Its steps are bigger at the levels where a new gear tier comes in (3, 5, 7 and 9),
        // because the player gets more there. Health keeps a fight at about the same number of
        // rounds. Tuned with bin/simulate so no level above 1 runs harder than level 1, and most
        // run a little easier: a step of 1 in a heavy's Attack moves days lost by about a sixth,
        // so small changes here matter.
        2 => ['health' => 115, 'attack' => 111],
        3 => ['health' => 131, 'attack' => 135],
        4 => ['health' => 142, 'attack' => 150],
        5 => ['health' => 155, 'attack' => 173],
        6 => ['health' => 164, 'attack' => 194],
        7 => ['health' => 177, 'attack' => 219],
        8 => ['health' => 191, 'attack' => 238],
        9 => ['health' => 207, 'attack' => 264],
        10 => ['health' => 220, 'attack' => 285],
    ],

    'economy' => [
        // Supplies are the only currency. There is no money.
        // Starter. Supplies a new player starts with, carried.
        'starting_supplies' => 50,
    ],

    'events' => [
        // The chance, in percent, that a two-way event choice ends the less likely way:
        // its "sometimes" result instead of its "usually" result. config/events.php has the choices.
        'sometimes_percent' => 25,
        // Supplies an event gives or takes, by size.
        'supplies' => [
            'small' => 5,
            'medium' => 12,
        ],
        // Health an event gives or takes, by size, in percent of full health.
        // An event never drops a player below 1 health.
        'health_percent' => [
            'small' => 10,
            'medium' => 25,
        ],
    ],

    'healing' => [
        // The aid station's price for a heal from empty to full, at every level. A full heal costs
        // about what 2 Patrol wins bring in, and a part heal its share. It takes carried supplies
        // first, then stashed ones.
        'aid_station_full_heal' => 100,
        // Natural healing: minutes from empty to full health. Health comes back at this rate
        // except while a fight is open or the player is out until the daily reset.
        'natural_minutes_to_full' => 240,
    ],
];
