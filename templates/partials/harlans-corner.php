<?php

declare(strict_types=1);

/**
 * Harlan's corner in the safehouse: every briefing the player has had, to replay, and under it
 * every intel line they have found, in the order they found them. A replay pays no second drop.
 *
 * @var \FreeCountry\View\View $view
 * @var int $briefingsHad
 * @var int $firstBriefingLevel
 * @var list<string> $intel
 */

use FreeCountry\Controller\BriefingController;

$buttons = [];
for ($number = 1; $number <= $briefingsHad; $number++) {
    $buttons[] = ['label' => sprintf('Briefing %d', $number), 'href' => BriefingController::url($number, 1), 'note' => 'Replay. No second drop.'];
}
?>
<section class="panel intel" id="harlan" aria-labelledby="harlan-title">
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
<section class="panel intel" aria-labelledby="intel-list-title">
  <div class="panel__head">
    <h2 class="label" id="intel-list-title">Intel</h2>
  </div>
  <div class="panel__body">
<?php if ($intel === []): ?>
    <p>No intel yet. Story events on patrol leave it.</p>
<?php else: ?>
    <ol class="intel__list">
<?php foreach ($intel as $line): ?>
      <li><?= e($line) ?></li>
<?php endforeach ?>
    </ol>
<?php endif ?>
  </div>
</section>
