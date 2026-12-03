<?php

declare(strict_types=1);

/**
 * The balance file. Every game number lives here and nowhere else.
 *
 * Code reads these by name, for example $balance->int('patrol.per_day').
 * Change a number here and the whole game follows. Never hard-code a game number in code.
 *
 * These are starter entries. Real numbers arrive in Phase 2 (Core loop).
 * Use the 24-hour clock for times, written as four digits: "0400", not "4 a.m.".
 */

return [
    'clock' => [
        // The game's time zone. Every time a player sees is in this zone.
        'timezone' => 'America/New_York',
        // When the new game day starts, in game time.
        'daily_reset' => '0400',
    ],

    'patrol' => [
        // Patrols a player can run each game day.
        'per_day' => 20,
    ],

    'player' => [
        // Health a new player starts with.
        'starting_health' => 10,
        // The highest level a player can reach.
        'max_level' => 15,
    ],

    'economy' => [
        // Money a new player starts with.
        'starting_money' => 50,
    ],
];
