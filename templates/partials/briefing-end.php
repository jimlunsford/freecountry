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
<dl class="stats stats--two result__stats">
  <div class="stat stat--wide"><dt class="label">Supply drop</dt><dd class="readout text-loot"><?= e(sprintf('+%d supplies', $drop)) ?></dd></div>
</dl>
<p>Paid once, into what you carry, the first time you open the briefing.</p>
