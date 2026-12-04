<?php

declare(strict_types=1);

/**
 * Stash all as one tap, on the town screen under the status strip. The form carries the supplies
 * the page was shown with, so a double tap stashes once, and comes back to the town.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var \FreeCountry\Game\Town\TownRefusal|null $blocked Why nothing can move now: a fight or an event is open.
 */

use FreeCountry\Game\Town\TownRefusal;

$refusal = $blocked ?? ($state->supplies > 0 ? null : TownRefusal::NothingToStash);
$noteText = $refusal === null ? sprintf('%d supplies into the stash', $state->supplies) : $refusal->note();
?>
<form class="stash-all" method="post" action="/safehouse/stash-all">
  <?= $view->csrfField() ?>
  <input type="hidden" name="carried" value="<?= e($state->supplies) ?>">
  <input type="hidden" name="stashed" value="<?= e($state->stashed) ?>">
  <input type="hidden" name="back" value="town">
<?php if ($refusal === null): ?>
  <button class="btn" type="submit"><span class="btn__label"><span>Stash all</span><span class="btn__note"><?= e($noteText) ?></span></span></button>
<?php else: ?>
  <button class="btn" type="button" aria-disabled="true"><span class="btn__label"><span>Stash all</span><span class="btn__note"><?= e($noteText) ?></span></span></button>
<?php endif ?>
</form>
