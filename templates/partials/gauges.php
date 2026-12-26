<?php

declare(strict_types=1);

/**
 * Health, level and patrols left, a line each. Health is health as it stands now, natural healing
 * included.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 */
?>
<section class="gauges" aria-label="Your day">
  <?= $view->render('partials/meter', ['label' => 'Health', 'value' => $state->health, 'max' => $state->maxHealth, 'kind' => 'player']) ?>
  <?= $view->render('partials/level', ['state' => $state]) ?>
  <?= $view->render('partials/meter', ['label' => 'Patrols left', 'value' => $state->patrolsLeft, 'max' => $state->patrolsPerDay, 'kind' => 'neutral']) ?>
</section>
