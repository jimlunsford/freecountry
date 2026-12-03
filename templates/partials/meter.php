<?php

declare(strict_types=1);

/**
 * A segmented bar with its label and exact value, like "Health 07/10".
 *
 * Screen readers get one meter with a name and a value. The visible parts are
 * hidden from them so nothing is read twice.
 *
 * @var \FreeCountry\View\View $view
 * @var string $label
 * @var int $value
 * @var int $max
 * @var string $kind One of: player, threat, loot, neutral.
 */

use FreeCountry\View\Hud;

if (!in_array($kind, ['player', 'threat', 'loot', 'neutral'], true)) {
    throw new InvalidArgumentException(sprintf('Unknown meter kind "%s".', $kind));
}

$lit = Hud::litSegments($value, $max);
$width = strlen((string) $max);
?>
<div class="meter meter--<?= e($kind) ?>" role="meter" aria-label="<?= e($label) ?>" aria-valuemin="0" aria-valuemax="<?= e($max) ?>" aria-valuenow="<?= e(max(0, min($value, $max))) ?>" aria-valuetext="<?= e($value) ?> of <?= e($max) ?>">
  <div class="meter__head" aria-hidden="true">
    <span class="label"><?= e($label) ?></span>
    <span class="meter__value readout"><?= e(Hud::pad($value, $width)) ?>/<?= e($max) ?></span>
  </div>
  <div class="bar" aria-hidden="true">
<?php for ($segment = 0; $segment < Hud::SEGMENTS; $segment++): ?>
    <span class="<?= e($segment < $lit ? 'bar__seg is-lit' : 'bar__seg') ?>"></span>
<?php endfor ?>
  </div>
</div>
