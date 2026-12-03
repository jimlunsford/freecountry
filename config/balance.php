<?php

declare(strict_types=1);

/**
 * The balance file. Every game number lives here and nowhere else.
 *
 * Code reads these by name, for example $balance->int('patrol.per_day').
 * Change a number here and the whole game follows. Never hard-code a game number in code.
 *
 * Numbers marked "Starter" are placeholders. Phase 2 (Core loop) sets the real values.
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
        // Starter. Phase 2 sets the real value.
        // Patrols a player can run each game day.
        'per_day' => 20,
    ],

    'player' => [
        // Starter. Phase 2 sets the real value.
        // Health a new player starts with.
        'starting_health' => 10,
        // The highest level a player can reach. This is the cap for chapter one.
        // It rises with each chapter.
        'max_level' => 10,
    ],

    'economy' => [
        // Supplies are the only currency. There is no money.
        // Starter. Phase 2 sets the real value.
        // Supplies a new player starts with.
        'starting_supplies' => 50,
    ],
];
