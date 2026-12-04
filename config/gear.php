<?php

declare(strict_types=1);

/**
 * The gear, by id. A stand-in: Phase 3, prompt 2 replaces it when it builds gear.
 *
 * Each key names a gear file in the content folder, gear/<key>.json, and its list holds that
 * file's item ids, lowest tier or grade first. The content holds every name and card line. This
 * file holds no game logic yet, only the ids, so bin/content-check can match the content to them.
 * Prompt 2 adds each item's slot, tier, level and numbers. Until then every player fights as if
 * wearing Dutch's tier for their level: gear.tiers in config/balance.php.
 *
 * dutch-weapons, dutch-armor  Dutch's weapon and armor ladders, a new one every 2 levels.
 * kit-*                       The kit slot: two or three grades of each kind.
 * drops-<faction>             Each faction's drops: five weapons, then five armor, a little
 *                             better than Dutch's at each tier.
 */

return [
    'dutch-weapons' => ['farm-shotgun', 'deer-rifle', 'patrol-carbine', 'captured-akm', 'm4-carbine'],
    'dutch-armor' => ['canvas-work-coat', 'leather-riding-jacket', 'soft-vest', 'steel-plate-carrier', 'army-plate-carrier'],
    'kit-scope' => ['red-dot-sight', 'hunting-scope', 'combat-optic'],
    'kit-trauma-kit' => ['first-aid-kit', 'trauma-kit', 'ifak'],
    'kit-insert' => ['steel-insert', 'ceramic-insert'],
    'kit-radio' => ['walkie-talkie', 'scanner-radio', 'prc-152'],
    'drops-russia' => [
        'makarov-pm', 'aks-74u', 'ak-74m', 'ak-12', 'pkm',
        'gorka-suit', '6b5-vest', '6b23-vest', '6b45-vest', '6b43-vest',
    ],
    'drops-el-corredor' => [
        '38-super', 'sawed-off-shotgun', 'cuerno-de-chivo', 'erre-quince', '50-caliber',
        'corredor-jacket', 'corredor-chest-rig', 'corredor-soft-vest', 'corredor-plate-carrier', 'corredor-heavy-plate-carrier',
    ],
    'drops-china' => [
        'qsz-92', 'qcw-05', 'type-95', 'qbz-191', 'qjy-88',
        'type-07-uniform', 'pla-chest-rig', 'pla-soft-vest', 'pla-plate-carrier', 'pla-heavy-plate-carrier',
    ],
    'drops-north-korea' => [
        'baekdusan', 'type-49', 'type-58', 'type-88', 'type-73',
        'kpa-uniform', 'kpa-chest-rig', 'kpa-soft-vest', 'kpa-plate-carrier', 'raider-plate-carrier',
    ],
    'drops-iran-cells' => [
        'tondar', 'kl-762', 'masaf', 'nakhjir', 'am50-sayyad',
        'insurgent-jacket', 'insurgent-chest-rig', 'insurgent-soft-vest', 'insurgent-plate-carrier', 'insurgent-heavy-plate-carrier',
    ],
    'drops-la-llave' => [
        'm9', 'breaching-shotgun', 'm16a2', 'm14', 'm249',
        'la-llave-jacket', 'la-llave-chest-rig', 'la-llave-soft-vest', 'la-llave-plate-carrier', 'breachers-armor',
    ],
];
