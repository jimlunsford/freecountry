<?php

declare(strict_types=1);

/**
 * The Gear tab: who the player is, their stats with what gear adds, what they wear, what their pack
 * holds and their record. A worn item's Swap button lists the pack's items for its slot, with what
 * each would change. A pack item can be worn from there, or left behind after a confirm. Worn kit
 * can come off into the pack when it has room.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Account\Player $player
 * @var \FreeCountry\Game\PlayerState $state
 * @var \FreeCountry\View\GearText $text
 * @var \FreeCountry\Game\Gear\GearRefusal|null $blocked Why gear can't change now: a fight or an event is open.
 * @var array{kind: string, text: string}|null $flash
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var string $feedTime
 * @var string $feedZone
 */

use FreeCountry\Game\Gear\GearRefusal;
use FreeCountry\Game\Gear\Slot;

$inventory = $state->inventory;
$stats = $state->stats;
$loadout = $stats->loadout;

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
if ($blocked !== null) {
    $bodyHtml .= $view->render('partials/notice', ['kind' => 'alert', 'text' => $blocked->message($inventory->packSize)]);
}

// Who you are.
$bodyHtml .= '<section class="panel gear-panel" aria-labelledby="gear-who">'
    . '<div class="panel__head"><h2 class="label" id="gear-who">Who you are</h2></div>'
    . '<div class="panel__body gear-who">'
    . '<p class="gear-who__name">' . e($player->name) . '</p>'
    . '<p class="label">' . e($player->background->label()) . '</p>'
    . $view->render('partials/level', ['state' => $state])
    . '</div></section>';

// Stats: each the base plus what gear adds.
$statRows = [
    ['Health', sprintf('%d/%d', $state->health, $state->maxHealth), 'readout text-player', sprintf('%d base, +0 gear', $state->maxHealth)],
    ['Attack', (string) $stats->attack, 'readout', sprintf('%d base, %+d gear', $stats->baseAttack(), $loadout->attack())],
    ['Defense', (string) $stats->defense, 'readout', sprintf('%d base, %+d gear', $stats->baseDefense(), $loadout->defense())],
];
// Health takes the whole row, so a long readout like 190/190 never wraps.
$bodyHtml .= '<section class="panel gear-panel" aria-labelledby="gear-stats">'
    . '<div class="panel__head"><h2 class="label" id="gear-stats">Stats</h2></div>'
    . '<dl class="stats stats--two gear-stats">';
foreach ($statRows as $index => [$label, $value, $class, $note]) {
    $bodyHtml .= '<div class="' . ($index === 0 ? 'stat stat--wide' : 'stat') . '"><dt class="label">' . e($label) . '</dt><dd class="' . e($class) . '">' . e($value) . '</dd>'
        . '<dd class="stat__note">' . e($note) . '</dd></div>';
}
$bodyHtml .= '</dl></section>';

// Equipped.
$bodyHtml .= '<section class="panel gear-panel" aria-labelledby="gear-worn">'
    . '<div class="panel__head"><h2 class="label" id="gear-worn">Equipped</h2></div>'
    . '<div class="panel__body gear-list">';
foreach (Slot::cases() as $slot) {
    $worn = $inventory->worn($slot);
    $choices = count($inventory->packFor($slot));
    $swap = match (true) {
        $blocked !== null => ['label' => $worn === null ? 'Wear kit' : 'Swap', 'disabled' => true, 'note' => $blocked->note()],
        $choices === 0 => ['label' => $worn === null ? 'Wear kit' : 'Swap', 'disabled' => true, 'note' => 'Nothing in your pack for it'],
        default => ['label' => $worn === null ? 'Wear kit' : 'Swap', 'href' => '/gear/swap?slot=' . $slot->value, 'note' => sprintf('%d in your pack', $choices)],
    };
    if ($worn === null) {
        $bodyHtml .= '<div class="gear-item gear-item--empty"><h3 class="gear-item__name">No kit</h3>'
            . '<p class="gear-item__card">Kit adds to a move or a number: a scope to Aim, a trauma kit to Bandage, a plate carrier insert to Defense, or a radio to the events on patrol.</p>'
            . $view->render('partials/gear-buttons', ['buttons' => [$swap]])
            . '</div>';
        continue;
    }
    // Kit can come off into the pack. A weapon or armor can only be swapped.
    $buttons = [$swap];
    if ($slot === Slot::Kit) {
        $buttons[] = match (true) {
            $blocked !== null => ['label' => 'Take off', 'disabled' => true, 'note' => $blocked->note()],
            $inventory->packFull() => ['label' => 'Take off', 'disabled' => true, 'note' => GearRefusal::PackFull->note()],
            default => [
                'label' => 'Take off',
                'post' => '/gear/take-off',
                'fields' => ['item' => (string) $worn->id, 'id' => $worn->item->id],
                'note' => 'Into your pack',
            ],
        };
    }
    $bodyHtml .= $view->render('partials/gear-item', [
        'item' => $worn->item,
        'text' => $text,
        'headingLevel' => 3,
        'price' => '',
        'note' => '',
        'changes' => [],
        'buttons' => $buttons,
    ]);
}
$bodyHtml .= '</div></section>';

// The pack.
$pack = $inventory->pack;
$bodyHtml .= '<section class="panel gear-panel" aria-labelledby="gear-pack">'
    . '<div class="panel__head"><h2 class="label" id="gear-pack">Pack</h2>'
    . '<span class="readout">' . e(sprintf('%d/%d', count($pack), $inventory->packSize)) . '<span class="sr-only"> items</span></span></div>'
    . '<div class="panel__body gear-list">';
if ($pack === []) {
    $bodyHtml .= '<p>Your pack is empty. Gear you pack goes here.</p>';
}
foreach ($pack as $owned) {
    $item = $owned->item;
    $wearable = $item->wearableAt($state->level);
    $buttons = match (true) {
        $blocked !== null => [
            ['label' => 'Wear', 'disabled' => true, 'note' => $blocked->note()],
            ['label' => 'Leave', 'disabled' => true, 'note' => $blocked->note()],
        ],
        default => [
            $wearable
                ? ['label' => 'Wear', 'href' => '/gear/swap?slot=' . $item->slot->value]
                : ['label' => 'Wear', 'disabled' => true, 'note' => sprintf('Level %d needed', $item->level)],
            $item->isBoss()
                ? ['label' => 'Leave', 'disabled' => true, 'note' => GearRefusal::BossGear->note()]
                : ['label' => 'Leave', 'href' => '/gear/leave?item=' . $owned->id],
        ],
    };
    $bodyHtml .= $view->render('partials/gear-item', [
        'item' => $item,
        'text' => $text,
        'headingLevel' => 3,
        'price' => '',
        'note' => '',
        'changes' => [],
        'buttons' => $buttons,
    ]);
}
$bodyHtml .= '</div></section>';

// Your record.
$bodyHtml .= '<section class="panel gear-panel" aria-labelledby="gear-record">'
    . '<div class="panel__head"><h2 class="label" id="gear-record">Your record</h2></div>'
    . '<dl class="stats stats--two gear-stats"><div class="stat stat--wide"><dt class="label">Fights won</dt><dd class="readout">' . e($state->fightsWon) . '</dd></div></dl>'
    . '</section>';
?>
<?= $view->scene([
    'kicker' => 'Your gear',
    'heading' => 'Gear',
    'art' => 'portrait-player-' . $player->background->value,
    'artAlt' => sprintf('Your portrait: %s, %s.', $player->name, strtolower($player->background->label())),
    'portrait' => true,
    'hud' => ['ID', 'Feed 03', 'Columbus IN', $feedTime . ' ' . $feedZone],
    'paragraphs' => ['What you wear counts in every fight. Swap a piece for one from your pack.'],
    'bodyHtml' => $bodyHtml,
    'actions' => [
        ['label' => 'Patrol', 'href' => '/patrol', 'primary' => true],
        ['label' => 'Town', 'href' => '/town'],
    ],
]) ?>
