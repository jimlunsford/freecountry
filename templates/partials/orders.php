<?php

declare(strict_types=1);

/**
 * Harlan's panel on the town. His current order, from the last briefing the player had, sits
 * above the standing order for the game day, which rotates at 0400. When a briefing is due, the
 * standing order becomes a button: "Harlan wants to see you." Once the level 8 briefing opens
 * Bakalar, the boss's button sits under it, marked Soon until Phase 4, prompt 3 builds the run.
 *
 * @var \FreeCountry\View\View $view
 * @var string $speaker Who speaks, from the content.
 * @var string $standing The standing order for the game day.
 * @var string|null $current The current order, or null before the first briefing.
 * @var array{story: int, briefing: int, note: string|null}|null $due The briefing that is due: the
 *     story's serial and the briefing's number for its form, and why it can't open now, if so.
 * @var bool $bakalar Show the boss's button: Bakalar is open and not beaten.
 */

$buttons = [];
if ($due !== null) {
    $buttons[] = $due['note'] === null
        ? [
            'label' => 'Harlan wants to see you.',
            'post' => '/briefing',
            'fields' => ['story' => (string) $due['story'], 'briefing' => (string) $due['briefing']],
            'primary' => true,
        ]
        : ['label' => 'Harlan wants to see you.', 'disabled' => true, 'note' => $due['note']];
}
if ($bakalar) {
    $buttons[] = ['label' => 'Bakalar', 'disabled' => true, 'note' => 'Soon'];
}
?>
<section class="panel voice" aria-labelledby="orders-title">
  <div class="panel__head">
    <h2 class="label" id="orders-title">Standing orders</h2>
  </div>
  <div class="panel__body dialogue__body">
    <?= $view->art('portrait-harlan', '', 'dialogue__portrait') ?>
    <div>
      <p class="label voice__speaker"><?= e($speaker) ?></p>
<?php if ($current !== null): ?>
      <p class="label">Current order</p>
      <p><?= e($current) ?></p>
<?php endif ?>
<?php if ($due === null): ?>
      <p><?= e($standing) ?></p>
<?php endif ?>
    </div>
  </div>
<?php if ($buttons !== []): ?>
  <div class="panel__body">
<?= $view->render('partials/gear-buttons', ['buttons' => $buttons]) ?>
  </div>
<?php endif ?>
</section>
