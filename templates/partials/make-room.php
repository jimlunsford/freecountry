<?php

declare(strict_types=1);

/**
 * A full pack while a drop or boss gear waits: what's in it, each with Leave, which asks first and
 * comes back here. Boss gear stays, so its Leave is off.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\Gear\Inventory $inventory
 * @var \FreeCountry\View\GearText $text
 * @var string $back Where a Leave comes back to: "result" for a drop, or "run" for boss gear.
 */

use FreeCountry\Game\Gear\GearRefusal;
?>
<section class="room">
  <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => GearRefusal::PackFull->message($inventory->packSize)]) ?>
  <ul class="make-room" aria-label="Your pack">
<?php foreach ($inventory->pack as $owned): ?>
    <li class="make-room__item">
      <span class="make-room__name"><?= e($text->name($owned->item)) ?></span>
      <span class="make-room__adds readout"><?= e($text->adds($owned->item)) ?></span>
      <?= $view->render('partials/gear-buttons', ['buttons' => [$owned->item->isBoss() ? ['label' => 'Leave', 'disabled' => true, 'note' => GearRefusal::BossGear->note()] : ['label' => 'Leave', 'href' => '/gear/leave?item=' . $owned->id . '&back=' . $back]]]) ?>
    </li>
<?php endforeach ?>
  </ul>
</section>
