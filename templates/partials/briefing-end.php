<?php

declare(strict_types=1);

/**
 * The end of a briefing, under its last card: the new order and the supply drop. Skip lands here,
 * so skipping never costs the drop. The drop is paid once, when the briefing opens, so a replay
 * shows it and pays nothing.
 *
 * @var \FreeCountry\View\View $view
 * @var string $speaker Harlan's name, from the content.
 * @var string $order The briefing's new order, from the content.
 * @var int $drop The briefing's supply drop.
 */
?>
<?= $view->render('partials/voice', [
    'id' => 'order-title',
    'headingLevel' => 2,
    'title' => 'New order',
    'speaker' => $speaker,
    'line' => $order,
    'art' => 'portrait-harlan',
]) ?>
<div class="paid">
  <p class="paid__sum"><span class="haul__what">Supply drop</span> <span class="readout text-loot"><?= e(sprintf('+%d supplies', $drop)) ?></span></p>
  <p class="paid__why">Paid once, into what you carry, the first time you open the briefing.</p>
</div>
