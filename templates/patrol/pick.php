<?php

declare(strict_types=1);

/**
 * The patrol screen between patrols: pick a risk, or read why there is no patrol now.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var int $serial The latest patrol's serial, 0 before the first. The forms carry it.
 * @var \FreeCountry\Game\Patrol\Refusal|null $blocked Why no patrol can start now.
 * @var array{story: int, briefing: int}|null $briefing Harlan's briefing, when it is what waits: the
 *     story's serial and the briefing's number for the form that opens it.
 * @var array{kind: string, text: string}|null $flash
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var string $feedTime
 * @var string $feedZone
 */

use FreeCountry\Game\Patrol\Refusal;
use FreeCountry\Game\Patrol\Risk;

$way = match (true) {
    $blocked === Refusal::DropWaiting => ['label' => 'Your drop', 'href' => '/patrol/result', 'primary' => true],
    $briefing !== null => ['label' => 'Harlan wants to see you.', 'post' => '/briefing', 'fields' => ['story' => (string) $briefing['story'], 'briefing' => (string) $briefing['briefing']], 'primary' => true],
    default => ['label' => 'Town', 'href' => '/town', 'primary' => $blocked !== null],
};
?>
<div class="scr">
  <?= $view->render('partials/view', ['title' => 'Pick your risk', 'art' => 'scene-patrol', 'alt' => 'A county road at night, power lines running to the horizon.', 'left' => ['Live', 'Patrol'], 'feed' => 'Feed 02', 'right' => ['Columbus IN', $feedTime . ' ' . $feedZone], 'live' => true, 'tall' => true, 'spoken' => 'Patrol']) ?>
  <div class="scr__day">
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
    <?= $view->render('partials/gauges', ['state' => $state]) ?>
<?php if ($blocked !== null): ?>
    <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => $blocked->message($resetTime . ' ' . $resetZone)]) ?>
    <div class="scr__go scr__go--snug"><?= $view->render('partials/button', ['b' => $way, 'class' => 'scr__lead', 'index' => '01']) ?></div>
<?php endif ?>
    <div class="<?= e($blocked === null ? 'risks' : 'risks risks--off') ?>">
<?php foreach (Risk::cases() as $number => $risk): ?>
      <?= $view->render('partials/button', [
          'b' => $blocked === null
              ? ['label' => $risk->label(), 'post' => '/patrol', 'fields' => ['risk' => $risk->value, 'patrol' => (string) $serial], 'note' => $risk->note(), 'primary' => $risk === Risk::Patrol]
              : ['label' => $risk->label(), 'disabled' => true, 'note' => $blocked->note()],
          'class' => $blocked === null ? 'scr__lead' : 'tile',
          'index' => sprintf('%02d', $number + ($blocked === null ? 1 : 2)),
      ]) ?>
<?php endforeach ?>
    </div>
  </div>
  <div class="scr__voices"><?= $view->render('partials/tally', ['state' => $state, 'secondsLeft' => $secondsLeft, 'resetTime' => $resetTime, 'resetZone' => $resetZone]) ?></div>
<?php if ($blocked === null): ?>
  <div class="scr__out"><?= $view->render('partials/button', ['b' => $way, 'class' => 'btn--compact', 'index' => '04']) ?></div>
<?php endif ?>
</div>
