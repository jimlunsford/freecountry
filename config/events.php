<?php

declare(strict_types=1);

/**
 * What each patrol event does, by id. Game logic only.
 *
 * The words (the title, the scene, each choice's label and the lines after it) live in the
 * content folder, in events/<id>.json, under the same event and choice ids. bin/content-check
 * checks that the content and this file name the same events and choices.
 *
 * Each event lists its choices. A choice has one result, "always", or two: a "usually" result
 * and a less likely "sometimes" result. The chance of "sometimes" is events.sometimes_percent in
 * config/balance.php.
 *
 * A result is a list of effects. [] means nothing happens.
 *
 *   gain_supplies, lose_supplies   "small" or "medium". The amounts are events.supplies in
 *                                  config/balance.php. A loss comes out of carried supplies.
 *   gain_health, lose_health       "small" or "medium". The amounts are events.health_percent,
 *                                  a share of full health. An event never drops a player below
 *                                  1 health.
 *   fight                          An enemy id from config/enemies.php. The fight works like
 *                                  any other fight, so a fight is the whole result.
 *
 * An event with no choice in the story has one choice: "fight", labeled "Fight", when the event
 * is a straight fight, and "move-on", labeled "Move on", otherwise.
 */

return [
    'cellar-door' => [
        'move-on' => ['always' => ['gain_supplies' => 'small']],
    ],
    'neighbor' => [
        'move-on' => ['always' => ['gain_supplies' => 'medium']],
    ],
    'trip-line' => [
        'move-on' => ['always' => ['lose_health' => 'small']],
    ],
    'open-channel' => [
        'move-on' => ['always' => ['gain_supplies' => 'medium']],
    ],
    'checkpoint' => [
        'wait-in-line' => ['usually' => [], 'sometimes' => ['lose_supplies' => 'small']],
        'go-around' => ['usually' => [], 'sometimes' => ['fight' => 'dog-team']],
    ],
    'halcon-bridge' => [
        'take-him' => ['always' => ['fight' => 'halcon']],
        'cross' => ['usually' => [], 'sometimes' => ['fight' => 'sicario']],
    ],
    'fever' => [
        'give' => ['always' => ['lose_supplies' => 'small']],
        'keep-moving' => ['always' => []],
    ],
    'pharmacy' => [
        'move-on' => ['always' => ['gain_supplies' => 'medium']],
    ],
    'overhead' => [
        'freeze' => ['usually' => [], 'sometimes' => ['fight' => 'motor-rifleman']],
        'run' => ['always' => ['lose_supplies' => 'small']],
    ],
    'cruiser' => [
        'move-on' => ['always' => ['gain_supplies' => 'medium']],
    ],
    'too-quiet' => [
        'fight' => ['always' => ['fight' => 'sicario']],
    ],
    'rain-barrel' => [
        'move-on' => ['always' => ['gain_health' => 'small']],
    ],
    'back-window' => [
        'move-on' => ['always' => ['lose_health' => 'small']],
    ],
    'collection-day' => [
        'step-in' => ['always' => ['fight' => 'enforcer']],
        'stay-out' => ['always' => []],
    ],
    'free-pack' => [
        'grab-it' => ['usually' => ['gain_supplies' => 'medium'], 'sometimes' => ['fight' => 'motor-rifleman']],
        'leave-it' => ['always' => []],
    ],
    'deep-end' => [
        'move-on' => ['always' => ['gain_supplies' => 'small']],
    ],
    'early-siren' => [
        'move-on' => ['always' => ['lose_health' => 'small']],
    ],
    'generator' => [
        'knock' => ['usually' => ['gain_supplies' => 'small'], 'sometimes' => ['fight' => 'halcon']],
        'leave-them' => ['always' => []],
    ],
    'loose-dog' => [
        'move-on' => ['always' => ['gain_supplies' => 'small']],
    ],
    'wide-tracks' => [
        'follow' => ['always' => ['fight' => 'monstruo-crew']],
        'note-it' => ['always' => []],
    ],
    'dugout' => [
        'move-on' => ['always' => ['gain_supplies' => 'medium']],
    ],
    'picnic-table' => [
        'take-him' => ['always' => ['fight' => 'recon-scout']],
        'back-off' => ['always' => []],
    ],
    'book-drop' => [
        'move-on' => ['always' => ['gain_health' => 'small']],
    ],
    'wrong-house' => [
        'move-on' => ['always' => ['lose_health' => 'small']],
    ],
    'water-main' => [
        'wade' => ['always' => ['lose_health' => 'small']],
        'cross-the-lot' => ['usually' => [], 'sometimes' => ['fight' => 'motor-rifleman']],
    ],
    'keys-in-it' => [
        'fight' => ['always' => ['fight' => 'sicario']],
    ],
    'church-basement' => [
        'move-on' => ['always' => ['gain_supplies' => 'medium']],
    ],
    'brass' => [
        'move-on' => ['always' => ['gain_supplies' => 'small']],
    ],
    'poster' => [
        'tear-it-down' => ['usually' => [], 'sometimes' => ['fight' => 'halcon']],
        'leave-it' => ['always' => []],
    ],
    'gas-can' => [
        'take-it' => ['usually' => ['gain_supplies' => 'medium'], 'sometimes' => ['fight' => 'enforcer']],
        'leave-it' => ['always' => []],
    ],
    'barn' => [
        'move-on' => ['always' => ['gain_supplies' => 'small']],
    ],
    'flare' => [
        'go-see' => ['usually' => ['gain_supplies' => 'small'], 'sometimes' => ['fight' => 'dog-team']],
        'stay-put' => ['always' => []],
    ],
    'made' => [
        'fight' => ['always' => ['fight' => 'motor-rifleman']],
    ],
    'third-level' => [
        'take' => ['usually' => ['gain_supplies' => 'medium'], 'sometimes' => ['fight' => 'motor-rifleman']],
        'leave-it' => ['always' => []],
    ],
    'railroad-ties' => [
        'move-on' => ['always' => ['lose_health' => 'small']],
    ],
    'still-warm' => [
        'move-on' => ['always' => ['gain_health' => 'small']],
    ],
    'on-the-air' => [
        'move-on' => ['always' => ['gain_supplies' => 'small']],
    ],
    'rubble' => [
        'dig' => ['always' => ['lose_health' => 'small', 'gain_supplies' => 'small']],
        'mark-it' => ['always' => []],
    ],
    'last-truck' => [
        'hit-it' => ['always' => ['fight' => 'vdv-paratrooper']],
        'let-it-pass' => ['always' => []],
    ],
    'ten-minutes' => [
        'move-on' => ['always' => ['gain_health' => 'small']],
    ],
];
