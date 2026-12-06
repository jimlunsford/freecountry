<?php

declare(strict_types=1);

/**
 * Harlan's panel on the town. His current order, from the last briefing the player had or the
 * Bakalar win, sits above the standing order for the game day, which rotates at 0400. When a
 * briefing is due, the standing order becomes a button: "Harlan wants to see you." Once the level 8
 * briefing opens Bakalar, the boss button sits under it, one boss at a time: ready, back to a run
 * that is on, or off with what it waits on. Once Columbus is free, the closing card's label sits
 * there instead, as a button that's off.
 *
 * @var \FreeCountry\View\View $view
 * @var string $speaker Who speaks, from the content.
 * @var string $standing The standing order for the game day.
 * @var string|null $current The current order, or null before the first briefing.
 * @var array{story: int, briefing: int, note: string|null}|null $due The briefing that is due: the
 *     story's serial and the briefing's number for its form, and why it can't open now, if so.
 * @var array{label: string, href?: string, post?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}|null $run
 *     The boss button, or null.
 * @var string|null $closing The closing card's label, once Columbus is free.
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
if ($run !== null) {
    // A briefing that is due leads: the run waits for it.
    $buttons[] = $due === null ? $run : ['primary' => false] + $run;
}
if ($closing !== null) {
    $buttons[] = ['label' => $closing, 'disabled' => true, 'note' => 'Soon'];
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
