<?php

declare(strict_types=1);

/**
 * The status strip at the top of the game screens: health, the level with its XP bar, patrols
 * left, supplies carried and stashed, and the time to the next daily reset. Health is health as
 * it stands now, natural healing included.
 *
 * The countdown is right when the page loads, with no JavaScript. app.js keeps it ticking and
 * reloads the page once the new day has started.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var string $resetTime The daily reset on the 24-hour clock, like "0400".
 * @var string $resetZone "EST" or "EDT", for the next reset.
 * @var int $secondsLeft Seconds until the next reset.
 */

use FreeCountry\View\Hud;
?>
<section class="status" aria-label="Your day">
  <?= $view->render('partials/meter', ['label' => 'Health', 'value' => $state->health, 'max' => $state->maxHealth, 'kind' => 'player']) ?>
  <?= $view->render('partials/level', ['state' => $state]) ?>
  <?= $view->render('partials/meter', ['label' => 'Patrols left', 'value' => $state->patrolsLeft, 'max' => $state->patrolsPerDay, 'kind' => 'neutral']) ?>
  <dl class="stats stats--two">
    <div class="stat">
      <dt class="label">Supplies carried</dt>
      <dd class="readout text-loot"><?= e(Hud::pad($state->supplies)) ?></dd>
    </div>
    <div class="stat">
      <dt class="label">Supplies stashed</dt>
      <dd class="readout text-loot"><?= e(Hud::pad($state->stashed)) ?></dd>
    </div>
    <div class="stat stat--wide">
      <dt class="label">New day at <?= e($resetTime) ?> <?= e($resetZone) ?></dt>
      <dd class="readout"><span data-countdown="<?= e($secondsLeft) ?>" aria-hidden="true"><?= e(Hud::countdown($secondsLeft)) ?></span><span class="sr-only"><?= e(Hud::duration($secondsLeft)) ?> left</span></dd>
    </div>
  </dl>
</section>
