<?php

declare(strict_types=1);

/**
 * The haul, in one row: what you carry, Stash all, and what's put away. The town and the safehouse
 * have it. The form carries the supplies the page was shown with, so a double tap stashes once, and
 * which of the two screens to come back to. With nothing to stash, or while nothing can move, the
 * button is off and says why.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var \FreeCountry\Game\Town\TownRefusal|null $blocked Why nothing can move now, if so: a fight or an event is open.
 * @var string $back Where Stash all comes back to: "town" or "safehouse".
 * @var bool $lead True makes Stash all the screen's rust button, as in the safehouse. In the town that's Patrol.
 */

use FreeCountry\Game\Town\TownRefusal;
use FreeCountry\View\Hud;

$refusal = $blocked ?? ($state->supplies > 0 ? null : TownRefusal::NothingToStash);
$stashAll = $refusal !== null
    ? ['label' => 'Stash all', 'disabled' => true, 'note' => $refusal->note()]
    : [
        'label' => 'Stash all',
        'post' => '/safehouse/stash-all',
        'fields' => ['carried' => (string) $state->supplies, 'stashed' => (string) $state->stashed, 'back' => $back],
        'note' => sprintf('%d supplies into the stash', $state->supplies),
        'primary' => $lead,
    ];
?>
<div class="haul">
  <p class="haul__box"><span class="readout text-loot"><?= e(Hud::pad($state->supplies)) ?></span> <span class="haul__what">Supplies carried</span></p>
  <?= $view->render('partials/button', ['b' => $stashAll, 'class' => 'haul__move', 'index' => '']) ?>
  <p class="haul__box"><span class="readout text-loot"><?= e(Hud::pad($state->stashed)) ?></span> <span class="haul__what">Supplies stashed</span></p>
</div>
