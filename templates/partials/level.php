<?php

declare(strict_types=1);

/**
 * The player's level, with a bar of the XP won toward the next one: "Level 3" over "150/600 XP".
 * At the top level the bar is full and the readout says so. XP keeps counting there.
 *
 * Screen readers get one meter with a name and a value. The visible parts are hidden from them
 * so nothing is read twice.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 */

use FreeCountry\View\Hud;

$top = $state->isTopLevel();
$into = $state->xpIntoLevel();
$span = $state->xpForLevel();
$max = $top ? 1 : $span;
$now = $top ? 1 : min($into, $span);
$lit = Hud::litSegments($now, $max);
$readout = $top ? 'Top level' : Hud::pad($into, strlen((string) $span)) . '/' . $span . ' XP';
$spoken = $top
    ? sprintf('Top level, %d XP', $state->xp)
    : sprintf('%d of %d XP toward level %d', $into, $span, $state->level + 1);
?>
<div class="meter meter--neutral" role="meter" aria-label="<?= e('Level ' . $state->level) ?>" aria-valuemin="0" aria-valuemax="<?= e($max) ?>" aria-valuenow="<?= e($now) ?>" aria-valuetext="<?= e($spoken) ?>">
  <div class="meter__head" aria-hidden="true">
    <span class="label">Level <?= e($state->level) ?></span>
    <span class="meter__value readout"><?= e($readout) ?></span>
  </div>
  <div class="bar" aria-hidden="true">
<?php for ($segment = 0; $segment < Hud::SEGMENTS; $segment++): ?>
    <span class="<?= e($segment < $lit ? 'bar__seg is-lit' : 'bar__seg') ?>"></span>
<?php endfor ?>
  </div>
</div>
