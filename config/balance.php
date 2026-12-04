<?php

declare(strict_types=1);

/**
 * The balance file. Every game number lives here and nowhere else.
 *
 * Code reads these by name, for example $balance->int('patrol.per_day').
 * Change a number here and the whole game follows. Never hard-code a game number in code.
 *
 * The balance pass in Phase 2, prompt 3, checked every number the simulators play against the
 * Phase 2 targets and kept them. docs/decisions.md has the targets and the results. After changing
 * a number, run bin/simulate. "Starter" still marks the first guesses no target checks: Aim, Take
 * cover, Fall back and the starting supplies.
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
        //   pay_percent    What a win pays, in percent of the enemy's XP and supplies below. Supplies
        //                  found in events are paid the same way. Losses are never scaled.
        //   roles          How often each enemy role shows up, by weight. A weight of 0
        //                  means never. The weights don't need to add up to 100.
        'risks' => [
            // Safer and pays half: mostly scouts.
            'quiet' => [
                'event_percent' => 25,
                'pay_percent' => 50,
                'roles' => ['scout' => 55, 'rifleman' => 25, 'specialist' => 15, 'heavy' => 5],
            ],
            // The middle: riflemen and specialists most.
            'patrol' => [
                'event_percent' => 20,
                'pay_percent' => 100,
                'roles' => ['scout' => 22, 'rifleman' => 36, 'specialist' => 28, 'heavy' => 14],
            ],
            // Harder and pays double: mostly heavies.
            'hunt' => [
                'event_percent' => 15,
                'pay_percent' => 200,
                'roles' => ['scout' => 5, 'rifleman' => 15, 'specialist' => 30, 'heavy' => 50],
            ],
        ],
        // Which side a patrol runs into, by weight: about half Russia and half El Corredor.
        'factions' => ['russia' => 50, 'el-corredor' => 50],
    ],

    'player' => [
        // Full health. Everyone is back to full at the daily reset.
        // Phase 3 adds health with each level; this is the number at every level until then.
        'max_health' => 100,
        // The highest level a player can reach. This is the cap for chapter one.
        // It rises with each chapter.
        'max_level' => 10,
        // The player's base Attack and Defense in a fight. Phase 3 adds level, gear and
        // background bonuses on top.
        'attack' => 12,
        'defense' => 6,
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
        // Bandage: health back, and its cost in carried supplies. With fewer supplies
        // carried, it heals nothing and the enemy still gets its turn.
        'bandage_heal' => 15,
        'bandage_cost' => 20,
        // Starter. Fall back: the chance, in percent, to get away. A failure gives the enemy a hit
        // that can't miss.
        'fall_back_percent' => 60,
        // The low-health line shows when health drops under this percent of full health.
        'low_health_percent' => 30,
    ],

    'enemies' => [
        // Each role's numbers. Every enemy of a role uses them: in this phase roles differ
        // only in their numbers. XP and supplies are what a win pays on Patrol. Quiet and Hunt
        // scale them by their pay_percent.
        'scout' => ['health' => 24, 'attack' => 8, 'defense' => 2, 'xp' => 10, 'supplies' => 30],
        'rifleman' => ['health' => 30, 'attack' => 13, 'defense' => 3, 'xp' => 15, 'supplies' => 45],
        'specialist' => ['health' => 32, 'attack' => 15, 'defense' => 4, 'xp' => 20, 'supplies' => 55],
        'heavy' => ['health' => 36, 'attack' => 20, 'defense' => 5, 'xp' => 30, 'supplies' => 70],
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
        // The aid station's price: supplies for each point of health it heals. A full heal costs
        // about what 2 Patrol wins bring in. It takes carried supplies first, then stashed ones.
        'aid_station_supplies_per_health' => 1,
        // Natural healing: minutes from empty to full health. Health comes back at this rate
        // except while a fight is open or the player is out until the daily reset.
        'natural_minutes_to_full' => 240,
    ],
];
