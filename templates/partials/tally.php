<?php

declare(strict_types=1);

/**
 * Supplies carried, supplies stashed and the time to the new day, in one row. The countdown is right
 * when the page loads, with no JavaScript. app.js keeps it ticking.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var string $resetTime The daily reset on the 24-hour clock, like "0400".
 * @var string $resetZone "EST" or "EDT", for the next reset.
 * @var int $secondsLeft Seconds until the next reset.
 */

use FreeCountry\View\Hud;
?>
<div class="tally">
  <p class="haul__box"><span class="readout text-loot"><?= e(Hud::pad($state->supplies)) ?></span> <span class="haul__what">Supplies carried</span></p>
  <p class="haul__box"><span class="readout text-loot"><?= e(Hud::pad($state->stashed)) ?></span> <span class="haul__what">Supplies stashed</span></p>
  <p class="haul__box"><span class="readout"><span data-countdown="<?= e($secondsLeft) ?>" aria-hidden="true"><?= e(Hud::countdown($secondsLeft)) ?></span><span class="sr-only"><?= e(Hud::duration($secondsLeft)) ?> left</span></span> <span class="haul__what">New day at <?= e($resetTime) ?> <?= e($resetZone) ?></span></p>
</div>
