<?php

declare(strict_types=1);

/**
 * Harlan's corner in the safehouse: every briefing the player has had, to replay, then the win
 * scene of every boss they have beaten and the closing card once Columbus is free. A replay pays
 * nothing: no second drop, no second win.
 *
 * @var \FreeCountry\View\View $view
 * @var int $briefingsHad
 * @var int $firstBriefingLevel
 * @var list<array{label: string, href: string, note: string}> $replays The win scenes and the closing card.
 */

use FreeCountry\Controller\BriefingController;

$buttons = [];
for ($number = 1; $number <= $briefingsHad; $number++) {
    $buttons[] = ['label' => sprintf('Briefing %d', $number), 'href' => BriefingController::url($number, 1), 'note' => 'Replay. No second drop.'];
}
foreach ($replays as $replay) {
    $buttons[] = $replay;
}
?>
<section class="panel corner" id="harlan" aria-labelledby="harlan-title">
  <div class="panel__head">
    <h2 class="label" id="harlan-title">Harlan's corner</h2>
  </div>
  <div class="panel__body">
<?php if ($buttons === []): ?>
    <p><?= e(sprintf('No briefings yet. Harlan calls you in at level %d.', $firstBriefingLevel)) ?></p>
<?php else: ?>
<?= $view->render('partials/gear-buttons', ['buttons' => $buttons]) ?>
<?php endif ?>
  </div>
</section>
