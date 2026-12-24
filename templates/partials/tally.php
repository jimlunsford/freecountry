<?php

declare(strict_types=1);

/**
 * Supplies carried, supplies stashed and the time to the new day, in one row.
 */

use FreeCountry\View\Hud;
?>
<div class="tally">
  <p class="haul__box"><span class="readout text-loot"><?= e(Hud::pad($state->supplies)) ?></span> <span class="haul__what">Supplies carried</span></p>
  <p class="haul__box"><span class="readout text-loot"><?= e(Hud::pad($state->stashed)) ?></span> <span class="haul__what">Supplies stashed</span></p>
  <p class="haul__box"><span class="readout"><span data-countdown="<?= e($secondsLeft) ?>" aria-hidden="true"><?= e(Hud::countdown($secondsLeft)) ?></span><span class="sr-only"><?= e(Hud::duration($secondsLeft)) ?> left</span></span> <span class="haul__what">New day at <?= e($resetTime) ?> <?= e($resetZone) ?></span></p>
</div>
