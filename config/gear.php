<?php

declare(strict_types=1);

/**
 * The gear, by id. Game logic only: each item's slot, and its tier or its kit grade. The item's
 * level and its numbers come from the gear section of config/balance.php, by that tier or grade.
 *
 * Each key names a gear file in the content folder, gear/<key>.json, and holds that file's items,
 * lowest tier or grade first. The content holds every name and card line. bin/content-check
 * checks that the content and this file name the same items, in the same order.
 *
 * An item is one of three kinds:
 *
 *   ['slot' => 'weapon', 'tier' => 1]                        Dutch's weapon at a tier, or his armor
 *                                                            with 'slot' => 'armor'.
 *   ['slot' => 'weapon', 'tier' => 1, 'faction' => 'russia']  A drop: a faction's weapon or armor.
 *   ['slot' => 'kit', 'kit' => 'scope', 'grade' => 1]        A kit grade: "scope", "trauma-kit",
 *                                                            "insert" or "radio".
 *
 * A weapon adds its tier's attack and armor its tier's defense, from gear.tiers, and a drop adds
 * gear.drop_bonus more. Each needs its tier's level: 1, 3, 5, 7 or 9. A kit grade's level and what
 * it adds are in gear.kit. Dutch has one weapon and one armor at every tier, and so does every
 * faction, for its drops: a drop comes from the beaten enemy's side, at the tier for the player's
 * level. Every kit grade in gear.kit has one item. The game checks all of it when it loads.
 */

return [
    // Dutch's weapons: one a tier.
    'dutch-weapons' => [
        'farm-shotgun' => ['slot' => 'weapon', 'tier' => 1],
        'deer-rifle' => ['slot' => 'weapon', 'tier' => 2],
        'patrol-carbine' => ['slot' => 'weapon', 'tier' => 3],
        'captured-akm' => ['slot' => 'weapon', 'tier' => 4],
        'm4-carbine' => ['slot' => 'weapon', 'tier' => 5],
    ],
    // Dutch's armor: one a tier.
    'dutch-armor' => [
        'canvas-work-coat' => ['slot' => 'armor', 'tier' => 1],
        'leather-riding-jacket' => ['slot' => 'armor', 'tier' => 2],
        'soft-vest' => ['slot' => 'armor', 'tier' => 3],
        'steel-plate-carrier' => ['slot' => 'armor', 'tier' => 4],
        'army-plate-carrier' => ['slot' => 'armor', 'tier' => 5],
    ],
    // Kit: the scope. Aim hits harder.
    'kit-scope' => [
        'red-dot-sight' => ['slot' => 'kit', 'kit' => 'scope', 'grade' => 1],
        'hunting-scope' => ['slot' => 'kit', 'kit' => 'scope', 'grade' => 2],
        'combat-optic' => ['slot' => 'kit', 'kit' => 'scope', 'grade' => 3],
    ],
    // Kit: the trauma kit. Bandage heals more.
    'kit-trauma-kit' => [
        'first-aid-kit' => ['slot' => 'kit', 'kit' => 'trauma-kit', 'grade' => 1],
        'trauma-kit' => ['slot' => 'kit', 'kit' => 'trauma-kit', 'grade' => 2],
        'ifak' => ['slot' => 'kit', 'kit' => 'trauma-kit', 'grade' => 3],
    ],
    // Kit: the plate carrier insert. More Defense in every round.
    'kit-insert' => [
        'steel-insert' => ['slot' => 'kit', 'kit' => 'insert', 'grade' => 1],
        'ceramic-insert' => ['slot' => 'kit', 'kit' => 'insert', 'grade' => 2],
    ],
    // Kit: the radio. More events on patrol.
    'kit-radio' => [
        'walkie-talkie' => ['slot' => 'kit', 'kit' => 'radio', 'grade' => 1],
        'scanner-radio' => ['slot' => 'kit', 'kit' => 'radio', 'grade' => 2],
        'prc-152' => ['slot' => 'kit', 'kit' => 'radio', 'grade' => 3],
    ],
    // Russia's drops: five weapons, then five armor, tiers 1 to 5.
    'drops-russia' => [
        'makarov-pm' => ['slot' => 'weapon', 'tier' => 1, 'faction' => 'russia'],
        'aks-74u' => ['slot' => 'weapon', 'tier' => 2, 'faction' => 'russia'],
        'ak-74m' => ['slot' => 'weapon', 'tier' => 3, 'faction' => 'russia'],
        'ak-12' => ['slot' => 'weapon', 'tier' => 4, 'faction' => 'russia'],
        'pkm' => ['slot' => 'weapon', 'tier' => 5, 'faction' => 'russia'],
        'gorka-suit' => ['slot' => 'armor', 'tier' => 1, 'faction' => 'russia'],
        '6b5-vest' => ['slot' => 'armor', 'tier' => 2, 'faction' => 'russia'],
        '6b23-vest' => ['slot' => 'armor', 'tier' => 3, 'faction' => 'russia'],
        '6b45-vest' => ['slot' => 'armor', 'tier' => 4, 'faction' => 'russia'],
        '6b43-vest' => ['slot' => 'armor', 'tier' => 5, 'faction' => 'russia'],
    ],
    // El Corredor's drops: five weapons, then five armor, tiers 1 to 5.
    'drops-el-corredor' => [
        '38-super' => ['slot' => 'weapon', 'tier' => 1, 'faction' => 'el-corredor'],
        'sawed-off-shotgun' => ['slot' => 'weapon', 'tier' => 2, 'faction' => 'el-corredor'],
        'cuerno-de-chivo' => ['slot' => 'weapon', 'tier' => 3, 'faction' => 'el-corredor'],
        'erre-quince' => ['slot' => 'weapon', 'tier' => 4, 'faction' => 'el-corredor'],
        '50-caliber' => ['slot' => 'weapon', 'tier' => 5, 'faction' => 'el-corredor'],
        'corredor-jacket' => ['slot' => 'armor', 'tier' => 1, 'faction' => 'el-corredor'],
        'corredor-chest-rig' => ['slot' => 'armor', 'tier' => 2, 'faction' => 'el-corredor'],
        'corredor-soft-vest' => ['slot' => 'armor', 'tier' => 3, 'faction' => 'el-corredor'],
        'corredor-plate-carrier' => ['slot' => 'armor', 'tier' => 4, 'faction' => 'el-corredor'],
        'corredor-heavy-plate-carrier' => ['slot' => 'armor', 'tier' => 5, 'faction' => 'el-corredor'],
    ],
    // China's drops: five weapons, then five armor, tiers 1 to 5.
    'drops-china' => [
        'qsz-92' => ['slot' => 'weapon', 'tier' => 1, 'faction' => 'china'],
        'qcw-05' => ['slot' => 'weapon', 'tier' => 2, 'faction' => 'china'],
        'type-95' => ['slot' => 'weapon', 'tier' => 3, 'faction' => 'china'],
        'qbz-191' => ['slot' => 'weapon', 'tier' => 4, 'faction' => 'china'],
        'qjy-88' => ['slot' => 'weapon', 'tier' => 5, 'faction' => 'china'],
        'type-07-uniform' => ['slot' => 'armor', 'tier' => 1, 'faction' => 'china'],
        'pla-chest-rig' => ['slot' => 'armor', 'tier' => 2, 'faction' => 'china'],
        'pla-soft-vest' => ['slot' => 'armor', 'tier' => 3, 'faction' => 'china'],
        'pla-plate-carrier' => ['slot' => 'armor', 'tier' => 4, 'faction' => 'china'],
        'pla-heavy-plate-carrier' => ['slot' => 'armor', 'tier' => 5, 'faction' => 'china'],
    ],
    // North Korea's drops: five weapons, then five armor, tiers 1 to 5.
    'drops-north-korea' => [
        'baekdusan' => ['slot' => 'weapon', 'tier' => 1, 'faction' => 'north-korea'],
        'type-49' => ['slot' => 'weapon', 'tier' => 2, 'faction' => 'north-korea'],
        'type-58' => ['slot' => 'weapon', 'tier' => 3, 'faction' => 'north-korea'],
        'type-88' => ['slot' => 'weapon', 'tier' => 4, 'faction' => 'north-korea'],
        'type-73' => ['slot' => 'weapon', 'tier' => 5, 'faction' => 'north-korea'],
        'kpa-uniform' => ['slot' => 'armor', 'tier' => 1, 'faction' => 'north-korea'],
        'kpa-chest-rig' => ['slot' => 'armor', 'tier' => 2, 'faction' => 'north-korea'],
        'kpa-soft-vest' => ['slot' => 'armor', 'tier' => 3, 'faction' => 'north-korea'],
        'kpa-plate-carrier' => ['slot' => 'armor', 'tier' => 4, 'faction' => 'north-korea'],
        'raider-plate-carrier' => ['slot' => 'armor', 'tier' => 5, 'faction' => 'north-korea'],
    ],
    // Iran's cells' drops: five weapons, then five armor, tiers 1 to 5.
    'drops-iran-cells' => [
        'tondar' => ['slot' => 'weapon', 'tier' => 1, 'faction' => 'iran-cells'],
        'kl-762' => ['slot' => 'weapon', 'tier' => 2, 'faction' => 'iran-cells'],
        'masaf' => ['slot' => 'weapon', 'tier' => 3, 'faction' => 'iran-cells'],
        'nakhjir' => ['slot' => 'weapon', 'tier' => 4, 'faction' => 'iran-cells'],
        'am50-sayyad' => ['slot' => 'weapon', 'tier' => 5, 'faction' => 'iran-cells'],
        'insurgent-jacket' => ['slot' => 'armor', 'tier' => 1, 'faction' => 'iran-cells'],
        'insurgent-chest-rig' => ['slot' => 'armor', 'tier' => 2, 'faction' => 'iran-cells'],
        'insurgent-soft-vest' => ['slot' => 'armor', 'tier' => 3, 'faction' => 'iran-cells'],
        'insurgent-plate-carrier' => ['slot' => 'armor', 'tier' => 4, 'faction' => 'iran-cells'],
        'insurgent-heavy-plate-carrier' => ['slot' => 'armor', 'tier' => 5, 'faction' => 'iran-cells'],
    ],
    // La Llave's drops: five weapons, then five armor, tiers 1 to 5.
    'drops-la-llave' => [
        'm9' => ['slot' => 'weapon', 'tier' => 1, 'faction' => 'la-llave'],
        'breaching-shotgun' => ['slot' => 'weapon', 'tier' => 2, 'faction' => 'la-llave'],
        'm16a2' => ['slot' => 'weapon', 'tier' => 3, 'faction' => 'la-llave'],
        'm14' => ['slot' => 'weapon', 'tier' => 4, 'faction' => 'la-llave'],
        'm249' => ['slot' => 'weapon', 'tier' => 5, 'faction' => 'la-llave'],
        'la-llave-jacket' => ['slot' => 'armor', 'tier' => 1, 'faction' => 'la-llave'],
        'la-llave-chest-rig' => ['slot' => 'armor', 'tier' => 2, 'faction' => 'la-llave'],
        'la-llave-soft-vest' => ['slot' => 'armor', 'tier' => 3, 'faction' => 'la-llave'],
        'la-llave-plate-carrier' => ['slot' => 'armor', 'tier' => 4, 'faction' => 'la-llave'],
        'breachers-armor' => ['slot' => 'armor', 'tier' => 5, 'faction' => 'la-llave'],
    ],
];
