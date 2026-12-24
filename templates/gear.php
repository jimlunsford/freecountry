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

$statRows = [
    ['Health', sprintf('%d/%d', $state->health, $state->maxHealth), 'readout text-player', sprintf('%d base, +0 gear', $state->maxHealth)],
    ['Attack', (string) $stats->attack, 'readout', sprintf('%d base, %+d gear', $stats->baseAttack(), $loadout->attack())],
    ['Defense', (string) $stats->defense, 'readout', sprintf('%d base, %+d gear', $stats->baseDefense(), $loadout->defense())],
];

// What you wear.
$wornHtml = '';
foreach (Slot::cases() as $slot) {
    $worn = $inventory->worn($slot);
    $choices = count($inventory->packFor($slot));
    $swap = match (true) {
        $blocked !== null => ['label' => $worn === null ? 'Wear kit' : 'Swap', 'disabled' => true, 'note' => $blocked->note()],
        $choices === 0 => ['label' => $worn === null ? 'Wear kit' : 'Swap', 'disabled' => true, 'note' => 'Nothing in your pack for it'],
        default => ['label' => $worn === null ? 'Wear kit' : 'Swap', 'href' => '/gear/swap?slot=' . $slot->value, 'note' => sprintf('%d in your pack', $choices)],
    };
    if ($worn === null) {
        $wornHtml .= '<div class="piece piece--beside"><div class="piece__top"><h3 class="piece__name">No kit</h3></div>'
            . '<p class="piece__card">Kit adds to a move or a number: a scope to Aim, a trauma kit to Bandage, a plate carrier insert to Defense, or a radio to the events on patrol.</p>'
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
    $wornHtml .= $view->render('partials/piece', [
        'item' => $worn->item,
        'text' => $text,
        'headingLevel' => 3,
        'beside' => true,
        'buttons' => $buttons,
    ]);
}

// What you carry.
$pack = $inventory->pack;
$packHtml = '';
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
    $packHtml .= $view->render('partials/piece', [
        'item' => $item,
        'text' => $text,
        'headingLevel' => 3,
        'beside' => true,
        'buttons' => $buttons,
    ]);
}
?>
<div class="scr scr--shelf">
  <div class="scr__side">
    <?= $view->render('partials/view', ['title' => 'Gear', 'art' => 'portrait-player-' . $player->background->value, 'alt' => sprintf('Your portrait: %s, %s.', $player->name, strtolower($player->background->label())), 'portrait' => true, 'left' => ['ID', 'Your gear'], 'feed' => 'Feed 03', 'right' => ['Columbus IN', $feedTime . ' ' . $feedZone], 'live' => false, 'tall' => false, 'spoken' => 'Your gear']) ?>
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
<?php if ($blocked !== null): ?>
    <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => $blocked->message($inventory->packSize)]) ?>
<?php endif ?>
    <section class="panel me" aria-labelledby="gear-who">
      <div class="panel__head"><h2 class="label" id="gear-who">Who you are</h2></div>
      <div class="me__body">
        <p class="me__name"><?= e($player->name) ?> <span class="you__background"><?= e($player->background->label()) ?></span></p>
        <?= $view->render('partials/level', ['state' => $state]) ?>
      </div>
    </section>
    <section class="panel stat3" aria-labelledby="gear-stats">
      <div class="panel__head"><h2 class="label" id="gear-stats">Stats</h2></div>
      <dl class="sums">
<?php foreach ($statRows as [$label, $value, $class, $note]): ?>
        <div class="stat3__one"><dt class="haul__what"><?= e($label) ?></dt><dd class="<?= e($class) ?>"><?= e($value) ?></dd><dd class="stat3__note"><?= e($note) ?></dd></div>
<?php endforeach ?>
      </dl>
    </section>
  </div>
  <div class="scr__shelf">
    <section class="panel" aria-labelledby="gear-worn">
      <div class="panel__head"><h2 class="label" id="gear-worn">Equipped</h2></div>
      <div class="panel__body">
        <p class="aside">What you wear counts in every fight. Swap a piece for one from your pack.</p>
        <div class="pieces pieces--worn"><?= $wornHtml ?></div>
      </div>
    </section>
    <section class="panel" aria-labelledby="gear-pack">
      <div class="panel__head"><h2 class="label" id="gear-pack">Pack</h2><span class="readout"><?= e(sprintf('%d/%d', count($pack), $inventory->packSize)) ?><span class="sr-only"> items</span></span></div>
      <div class="panel__body">
<?php if ($pack === []): ?>
        <p>Your pack is empty. Gear you pack goes here.</p>
<?php else: ?>
        <div class="pieces"><?= $packHtml ?></div>
<?php endif ?>
      </div>
    </section>
    <div class="scr__foot">
    <section class="panel record" aria-labelledby="gear-record">
      <h2 class="label" id="gear-record">Your record</h2>
      <dl><dt class="haul__what">Fights won</dt><dd class="readout"><?= e($state->fightsWon) ?></dd></dl>
    </section>
    <div class="scr__go scr__go--snug">
      <?= $view->render('partials/button', ['b' => ['label' => 'Patrol', 'href' => '/patrol', 'primary' => true], 'class' => 'scr__lead', 'index' => '01']) ?>
      <?= $view->render('partials/button', ['b' => ['label' => 'Town', 'href' => '/town'], 'class' => 'btn--compact scr__wide', 'index' => '02']) ?>
    </div>
    </div>
  </div>
</div>
