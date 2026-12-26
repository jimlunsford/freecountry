<?php

declare(strict_types=1);

/**
 * The confirm before an item in the pack is left behind. Left behind, it is gone for good, so
 * Keep it is the main action.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Account\Player $player
 * @var \FreeCountry\Game\PlayerState $state
 * @var \FreeCountry\Game\Gear\OwnedItem $item
 * @var string $back "gear", "result" to go back to the result screen, to make room for a drop, or
 *     "run" to go back to the boss run's, to make room for the boss gear.
 * @var \FreeCountry\View\GearText $text
 * @var \FreeCountry\Game\Gear\GearRefusal|null $blocked Why gear can't change now: a fight or an event is open.
 * @var array{kind: string, text: string}|null $flash
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var string $feedTime
 * @var string $feedZone
 */

$backUrl = match ($back) {
    'result' => '/patrol/result',
    'run' => '/run',
    default => '/gear',
};

$leave = $blocked === null
    ? [
        'label' => 'Leave it behind',
        'post' => '/gear/leave',
        'fields' => ['item' => (string) $item->id, 'id' => $item->item->id, 'back' => $back],
        'note' => sprintf('Your pack: %d of %d after', $state->inventory->packCount() - 1, $state->inventory->packSize),
    ]
    : ['label' => 'Leave it behind', 'disabled' => true, 'note' => $blocked->note()];
?>
<div class="scr">
  <?= $view->render('partials/view', ['title' => 'Leave it behind?', 'art' => 'portrait-player-' . $player->background->value, 'alt' => sprintf('Your portrait: %s, %s.', $player->name, strtolower($player->background->label())), 'portrait' => true, 'left' => ['ID', 'Your pack'], 'feed' => 'Feed 03', 'right' => ['Columbus IN', $feedTime . ' ' . $feedZone], 'live' => false, 'tall' => false, 'spoken' => 'Your pack']) ?>
  <div class="scr__day">
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
<?php if ($blocked !== null): ?>
    <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => $blocked->message($state->inventory->packSize)]) ?>
<?php endif ?>
    <div class="tells"><p>Gear you leave behind is gone for good.</p></div>
    <div class="panel panel__body"><?= $view->render('partials/piece', ['item' => $item->item, 'text' => $text, 'headingLevel' => 2]) ?></div>
    <div class="scr__go scr__go--snug">
      <?= $view->render('partials/button', ['b' => ['label' => 'Keep it', 'href' => $backUrl, 'primary' => true], 'class' => 'scr__lead', 'index' => '01']) ?>
      <?= $view->render('partials/button', ['b' => $leave, 'class' => 'btn--compact scr__wide', 'index' => '02']) ?>
    </div>
  </div>
</div>
