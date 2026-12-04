<?php

declare(strict_types=1);

/**
 * The enemies, by id. Game logic only: which side each one fights for and its role.
 *
 * Everything an enemy says or shows (its name, card, contact, attack and down lines) lives in
 * the content folder, in dialogue/<id>.json. Its numbers (health, damage, rewards) go in
 * config/balance.php when fights are built.
 *
 * faction  "russia" or "el-corredor".
 * role     "scout", "rifleman", "specialist" or "heavy". Scouts show up mostly on Quiet,
 *          heavies mostly on Hunt.
 *
 * These are the eight Columbus enemies. Phase 3 adds 16 more.
 */

return [
    'recon-scout' => ['faction' => 'russia', 'role' => 'scout'],
    'motor-rifleman' => ['faction' => 'russia', 'role' => 'rifleman'],
    'dog-team' => ['faction' => 'russia', 'role' => 'specialist'],
    'vdv-paratrooper' => ['faction' => 'russia', 'role' => 'heavy'],
    'halcon' => ['faction' => 'el-corredor', 'role' => 'scout'],
    'sicario' => ['faction' => 'el-corredor', 'role' => 'rifleman'],
    'enforcer' => ['faction' => 'el-corredor', 'role' => 'specialist'],
    'monstruo-crew' => ['faction' => 'el-corredor', 'role' => 'heavy'],
];
