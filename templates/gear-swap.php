<?php

declare(strict_types=1);

/**
 * Swap what the player wears in one slot for an item from the pack. Each item shows what wearing
 * it would change, as numbers, before the player taps Wear it. What comes off goes in the pack.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Account\Player $player
 * @var \FreeCountry\Game\PlayerState $state
 * @var \FreeCountry\Game\Gear\Slot $slot
 * @var \FreeCountry\View\GearText $text
 * @var \FreeCountry\Game\Gear\GearRefusal|null $blocked Why gear can't change now: a fight or an event is open.
 * @var array{kind: string, text: string}|null $flash
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var string $feedTime
 * @var string $feedZone
 */

$inventory = $state->inventory;
$worn = $inventory->worn($slot);
$choices = $inventory->packFor($slot);
$name = strtolower($slot->label());

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
if ($blocked !== null) {
    $bodyHtml .= $view->render('partials/notice', ['kind' => 'alert', 'text' => $blocked->message($inventory->packSize)]);
}

$bodyHtml .= '<section class="panel gear-panel" aria-labelledby="swap-worn">'
    . '<div class="panel__head"><h2 class="label" id="swap-worn">Wearing now</h2></div>'
    . '<div class="panel__body gear-list">';
$bodyHtml .= $worn === null
    ? '<p>No ' . e($name) . '.</p>'
    : $view->render('partials/gear-item', [
        'item' => $worn->item,
        'text' => $text,
        'headingLevel' => 3,
        'price' => '',
        'note' => '',
        'changes' => [],
        'buttons' => [],
    ]);
$bodyHtml .= '</div></section>';

$bodyHtml .= '<section class="panel gear-panel" aria-labelledby="swap-pack">'
    . '<div class="panel__head"><h2 class="label" id="swap-pack">From your pack</h2></div>'
    . '<div class="panel__body gear-list">';
if ($choices === []) {
    $bodyHtml .= '<p>Nothing in your pack for this slot.</p>';
}
foreach ($choices as $owned) {
    $item = $owned->item;
    $button = match (true) {
        $blocked !== null => ['label' => 'Wear it', 'disabled' => true, 'note' => $blocked->note()],
        !$item->wearableAt($state->level) => ['label' => 'Wear it', 'disabled' => true, 'note' => sprintf('Level %d needed', $item->level)],
        default => [
            'label' => 'Wear it',
            'post' => '/gear/wear',
            'fields' => ['item' => (string) $owned->id, 'id' => $item->id, 'worn' => (string) ($worn->id ?? 0)],
            'note' => $worn === null ? '' : 'What you wear now goes in your pack',
            'primary' => true,
        ],
    };
    $bodyHtml .= $view->render('partials/gear-item', [
        'item' => $item,
        'text' => $text,
        'headingLevel' => 3,
        'price' => '',
        'note' => '',
        'changes' => $text->changes($state->stats, $item),
        'buttons' => [$button],
    ]);
}
$bodyHtml .= '</div></section>';
?>
<?= $view->scene([
    'kicker' => 'Your gear',
    'heading' => $worn === null ? 'Wear ' . $name : 'Swap ' . $name,
    'art' => 'portrait-player-' . $player->background->value,
    'artAlt' => sprintf('Your portrait: %s, %s.', $player->name, strtolower($player->background->label())),
    'portrait' => true,
    'hud' => ['ID', 'Feed 03', 'Columbus IN', $feedTime . ' ' . $feedZone],
    'bodyHtml' => $bodyHtml,
    'actions' => [
        ['label' => 'Back to gear', 'href' => '/gear', 'primary' => $choices === [] || $blocked !== null],
        ['label' => 'Patrol', 'href' => '/patrol'],
    ],
]) ?>
