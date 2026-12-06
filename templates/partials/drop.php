<?php

declare(strict_types=1);

/**
 * A win's drop on the result screen: the item, its side's card line, what it adds and what wearing
 * it would change. The scene's actions offer Wear it, Pack it and Leave it. With a full pack the
 * panel says so and lists the pack, so the player can leave an item to make room, after a confirm.
 * Once the player chose, it says what they did.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\Gear\GearItem $item
 * @var \FreeCountry\Game\Patrol\DropStatus $status
 * @var list<array{label: string, from: string, to: string, change: string, sign: int}> $changes
 * @var bool $packFull
 * @var \FreeCountry\Game\Gear\Inventory $inventory
 * @var \FreeCountry\View\GearText $text
 * @var string|null $back Where a Leave comes back to: "result", the default, or "run" for boss gear.
 * @var string|null $title The panel's title: "Drop", the default, or "Boss gear".
 */

use FreeCountry\Game\Gear\GearRefusal;
use FreeCountry\Game\Patrol\DropStatus;

$back ??= 'result';
$title ??= 'Drop';
[$tag, $done] = match ($status) {
    DropStatus::Waiting => ['New', ''],
    DropStatus::Worn => ['Worn', 'You wear it now.'],
    DropStatus::Packed => ['Packed', 'It is in your pack.'],
    DropStatus::Left => ['Left', 'You left it behind.'],
};
?>
<section class="panel drop" aria-labelledby="drop-title">
  <div class="panel__head">
    <h2 class="label" id="drop-title"><?= e($title) ?></h2>
    <span class="badge badge--loot"><?= e($tag) ?></span>
  </div>
  <div class="panel__body gear-list">
    <?= $view->render('partials/gear-item', [
        'item' => $item,
        'text' => $text,
        'headingLevel' => 3,
        'price' => '',
        'note' => $done,
        'changes' => $changes,
        'buttons' => [],
    ]) ?>
<?php if ($status === DropStatus::Waiting && $packFull): ?>
    <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => GearRefusal::PackFull->message($inventory->packSize)]) ?>
    <ul class="make-room" aria-label="Your pack">
<?php foreach ($inventory->pack as $owned): ?>
      <li class="make-room__item">
        <span class="make-room__name"><?= e($text->name($owned->item)) ?></span>
        <span class="make-room__adds readout"><?= e($text->adds($owned->item)) ?></span>
        <?= $view->render('partials/gear-buttons', ['buttons' => [
            $owned->item->isBoss()
                ? ['label' => 'Leave', 'disabled' => true, 'note' => GearRefusal::BossGear->note()]
                : ['label' => 'Leave', 'href' => '/gear/leave?item=' . $owned->id . '&back=' . $back],
        ]]) ?>
      </li>
<?php endforeach ?>
    </ul>
<?php endif ?>
  </div>
</section>
