<?php

declare(strict_types=1);

/**
 * The balance file. Every game number lives here and nowhere else.
 *
 * Code reads these by name, for example $balance->int('patrol.per_day').
 * Change a number here and the whole game follows. Never hard-code a game number in code.
 *
 * Numbers marked "Starter" are first guesses. The balance pass in Phase 2, prompt 3, sets the
 * real values once patrols, fights and healing all work.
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
    ],

    'player' => [
        // Starter. Full health. Everyone is back to full at the daily reset.
        // Phase 3 adds health with each level; this is the number at every level until then.
        'max_health' => 100,
        // The highest level a player can reach. This is the cap for chapter one.
        // It rises with each chapter.
        'max_level' => 10,
    ],

    'economy' => [
        // Supplies are the only currency. There is no money.
        // Starter. Supplies a new player starts with, carried.
        'starting_supplies' => 50,
    ],

    'events' => [
        // Starter. The chance, in percent, that a two-way event choice ends the less likely way:
        // its "sometimes" result instead of its "usually" result. config/events.php has the choices.
        'sometimes_percent' => 25,
        // Starter. Supplies an event gives or takes, by size.
        'supplies' => [
            'small' => 5,
            'medium' => 12,
        ],
        // Starter. Health an event gives or takes, by size, in percent of full health.
        // An event never drops a player below 1 health.
        'health_percent' => [
            'small' => 10,
            'medium' => 25,
        ],
    ],
];
