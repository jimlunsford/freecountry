<?php

declare(strict_types=1);

/**
 * The aid station: how hurt you are and what you have, then the heal on offer with what it restores
 * and what it costs, carried supplies first, then stashed ones, and its button. Just after a heal,
 * what it did, in the same place. Reyes's line for the moment sits under the picture.
 *
 * Reyes's line says why no heal can happen while a fight or an event is open, and how far the
 * supplies reach when they pay for only part of a heal. Out until 0400, a notice says so too.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var string $walkIn The station's opening line, from the content.
 * @var string $speaker
 * @var string $line Reyes's line for the moment, placeholders filled.
 * @var \FreeCountry\Game\Heal $quote What a heal would do now.
 * @var \FreeCountry\Game\Heal|null $healed The heal that just happened, if one did.
 * @var \FreeCountry\Game\Town\TownRefusal|null $blocked Why no heal can happen now.
 * @var array{name: string, held: int, most: int, line: string|null, health: int, day: string, back: string}|null $wind
 *     The second wind, while out until 0400. See partials/second-wind.php.
 * @var string $reset The next daily reset, like "0400 EST".
 * @var array{kind: string, text: string}|null $flash
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var string $feedTime
 * @var string $feedZone
 */

use FreeCountry\Game\Heal;
use FreeCountry\Game\Town\TownRefusal;

// Where a heal's supplies come from, in words.
$paidFrom = static fn (Heal $heal): string => match (true) {
    $heal->cost === 0 => 'No cost.',
    $heal->fromStash === 0 => sprintf('All %d from what you carry.', $heal->cost),
    $heal->fromCarried === 0 => sprintf('All %d from your stash.', $heal->cost),
    default => sprintf('%d from what you carry, then %d from your stash.', $heal->fromCarried, $heal->fromStash),
};

$heal = $blocked === null
    ? [
        'label' => $quote->isPartial() ? 'Heal' : 'Heal to full',
        'post' => '/aid-station/heal',
        'fields' => ['carried' => (string) $state->supplies, 'stashed' => (string) $state->stashed, 'cost' => (string) $quote->cost],
        'note' => $quote->cost === 0 ? sprintf('+%d health, no cost', $quote->health) : sprintf('+%d health for %d supplies', $quote->health, $quote->cost),
        'primary' => true,
    ]
    : ['label' => 'Heal', 'disabled' => true, 'note' => $blocked->note()];

// The box over the button: what a heal just did, or what one would do now.
[$boxTitle, $boxStats, $boxFrom] = match (true) {
    $healed !== null => ['Healed', [
        ['label' => 'Health', 'value' => sprintf('%+d', $healed->health), 'class' => 'readout text-player'],
        ['label' => 'Supplies', 'value' => sprintf('%+d', -$healed->cost), 'class' => 'readout text-loot'],
    ], $paidFrom($healed)],
    $blocked === null => ['The heal', [
        ['label' => 'Health back', 'value' => sprintf('+%d', $quote->health), 'class' => 'readout text-player'],
        ['label' => 'Cost in supplies', 'value' => (string) $quote->cost, 'class' => 'readout text-loot'],
    ], $paidFrom($quote)],
    default => [null, [], ''],
};
?>
<div class="scr scr--aid">
  <?= $view->render('partials/view', ['title' => 'Aid station', 'art' => 'scene-aid-station', 'alt' => 'An aid station in a storefront: cots under a hanging lamp and a red cross on the wall.', 'left' => ['Live', 'Town'], 'feed' => 'Feed 03', 'right' => ['Aid station', $feedTime . ' ' . $feedZone], 'live' => true, 'tall' => false, 'spoken' => 'Town']) ?>
  <div class="scr__day">
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
    <?= $view->render('partials/gauges', ['state' => $state]) ?>
    <?= $view->render('partials/tally', ['state' => $state, 'secondsLeft' => $secondsLeft, 'resetTime' => $resetTime, 'resetZone' => $resetZone]) ?>
<?php if ($blocked === TownRefusal::OutUntilReset): ?>
    <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => $blocked->message($reset)]) ?>
<?php endif ?>
<?php if ($wind !== null): ?>
    <?= $view->render('partials/second-wind', $wind) ?>
<?php endif ?>
<?php if ($boxTitle !== null): ?>
    <section class="panel offer" aria-labelledby="aid-heal-title">
      <div class="panel__head"><h2 class="label" id="aid-heal-title"><?= e($boxTitle) ?></h2></div>
      <?= $view->render('partials/sums', ['stats' => $boxStats]) ?>
      <p class="offer__from"><?= e($boxFrom) ?></p>
    </section>
<?php endif ?>
    <div class="scr__go scr__go--snug">
      <?= $view->render('partials/button', ['b' => $heal, 'class' => $state->outUntilReset ? 'scr__wide' : 'scr__lead', 'index' => '01']) ?>
<?php if (!$state->outUntilReset): ?>
      <?= $view->render('partials/button', ['b' => ['label' => 'Patrol', 'href' => '/patrol'], 'class' => '', 'index' => '02']) ?>
<?php endif ?>
      <?= $view->render('partials/button', ['b' => ['label' => 'Town', 'href' => '/town', 'primary' => $blocked !== null], 'class' => $state->outUntilReset ? 'scr__wide' : '', 'index' => $state->outUntilReset ? '02' : '03']) ?>
    </div>
  </div>
  <div class="scr__voices story">
    <?= $view->render('partials/voice', ['id' => 'medic-title', 'headingLevel' => 2, 'title' => 'Medic', 'speaker' => $speaker, 'line' => $line, 'art' => 'portrait-reyes']) ?>
    <p class="aside"><?= e($walkIn) ?></p>
  </div>
</div>
