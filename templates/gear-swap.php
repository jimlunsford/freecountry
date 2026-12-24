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

$choicesHtml = '';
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
    $choicesHtml .= $view->render('partials/piece', [
        'item' => $item,
        'text' => $text,
        'headingLevel' => 3,
        'changes' => $text->changes($state->stats, $item),
        'buttons' => [$button],
    ]);
}
?>
<div class="scr scr--shelf scr--swap">
  <div class="scr__side">
    <?= $view->render('partials/view', ['title' => $worn === null ? 'Wear ' . $name : 'Swap ' . $name, 'art' => 'portrait-player-' . $player->background->value, 'alt' => sprintf('Your portrait: %s, %s.', $player->name, strtolower($player->background->label())), 'portrait' => true, 'left' => ['ID', 'Your gear'], 'feed' => 'Feed 03', 'right' => ['Columbus IN', $feedTime . ' ' . $feedZone], 'live' => false, 'tall' => false, 'spoken' => 'Your gear']) ?>
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
<?php if ($blocked !== null): ?>
    <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => $blocked->message($inventory->packSize)]) ?>
<?php endif ?>
    <section class="panel" aria-labelledby="swap-worn">
      <div class="panel__head"><h2 class="label" id="swap-worn">Wearing now</h2></div>
      <div class="panel__body">
<?php if ($worn === null): ?>
        <p>No <?= e($name) ?>.</p>
<?php else: ?>
        <?= $view->render('partials/piece', ['item' => $worn->item, 'text' => $text, 'headingLevel' => 3]) ?>
<?php endif ?>
      </div>
    </section>
  </div>
  <div class="scr__shelf">
    <section class="panel" aria-labelledby="swap-pack">
      <div class="panel__head"><h2 class="label" id="swap-pack">From your pack</h2></div>
      <div class="panel__body">
<?php if ($choices === []): ?>
        <p>Nothing in your pack for this slot.</p>
<?php else: ?>
        <div class="pieces"><?= $choicesHtml ?></div>
<?php endif ?>
      </div>
    </section>
    <div class="scr__go scr__go--snug">
<?php $lead = $choices === [] || $blocked !== null; ?>
      <?= $view->render('partials/button', ['b' => ['label' => 'Back to gear', 'href' => '/gear', 'primary' => $lead], 'class' => $lead ? 'scr__lead' : 'btn--compact scr__wide', 'index' => '01']) ?>
      <?= $view->render('partials/button', ['b' => ['label' => 'Patrol', 'href' => '/patrol'], 'class' => 'btn--compact scr__wide', 'index' => '02']) ?>
    </div>
  </div>
</div>
