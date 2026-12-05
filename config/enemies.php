<?php

declare(strict_types=1);

/**
 * The enemies, by id. Game logic only: which side each one fights for and its role.
 *
 * Everything an enemy says or shows (its name, card, contact, attack and down lines) lives in
 * the content folder, in dialogue/<id>.json. Its numbers (health, damage, rewards) are its role's,
 * in config/balance.php. Its portrait is enemy-<id> in public/assets/art/.
 *
 * faction  "russia", "el-corredor", "china", "north-korea", "iran-cells" or "la-llave".
 * role     "scout", "rifleman", "specialist" or "heavy". Scouts show up mostly on Quiet,
 *          heavies mostly on Hunt.
 *
 * The first eight are the Columbus enemies from Phase 2. The other 16 came with Writing Batch 2
 * and went on patrol in Phase 3, prompt 2. patrol.factions in config/balance.php sets how often each
 * side turns up. A win's drop comes from the beaten enemy's side (config/gear.php).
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
    'pathfinder' => ['faction' => 'china', 'role' => 'scout'],
    'pla-infantryman' => ['faction' => 'china', 'role' => 'rifleman'],
    'drone-operator' => ['faction' => 'china', 'role' => 'specialist'],
    'rocket-team' => ['faction' => 'china', 'role' => 'heavy'],
    'infiltrator' => ['faction' => 'north-korea', 'role' => 'scout'],
    'kpa-rifleman' => ['faction' => 'north-korea', 'role' => 'rifleman'],
    'raider' => ['faction' => 'north-korea', 'role' => 'specialist'],
    'shock-trooper' => ['faction' => 'north-korea', 'role' => 'heavy'],
    'cell-lookout' => ['faction' => 'iran-cells', 'role' => 'scout'],
    'insurgent-rifleman' => ['faction' => 'iran-cells', 'role' => 'rifleman'],
    'saboteur' => ['faction' => 'iran-cells', 'role' => 'specialist'],
    'sniper-team' => ['faction' => 'iran-cells', 'role' => 'heavy'],
    'spotter' => ['faction' => 'la-llave', 'role' => 'scout'],
    'gunrunner' => ['faction' => 'la-llave', 'role' => 'rifleman'],
    'smuggler' => ['faction' => 'la-llave', 'role' => 'specialist'],
    'breacher' => ['faction' => 'la-llave', 'role' => 'heavy'],
];
