<?php

declare(strict_types=1);

/**
 * The aid station: Reyes's line for the moment, then the heal on offer with what it restores and
 * what it costs, carried supplies first, then stashed ones. Just after a heal, what it did.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var string $walkIn The station's opening line, from the content.
 * @var string $speaker
 * @var string $line Reyes's line for the moment, placeholders filled.
 * @var \FreeCountry\Game\Heal $quote What a heal would do now.
 * @var \FreeCountry\Game\Heal|null $healed The heal that just happened, if one did.
 * @var \FreeCountry\Game\Town\TownRefusal|null $blocked Why no heal can happen now.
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

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
$bodyHtml .= $view->render('partials/status', [
    'state' => $state,
    'resetTime' => $resetTime,
    'resetZone' => $resetZone,
    'secondsLeft' => $secondsLeft,
]);
if (in_array($blocked, [TownRefusal::OutUntilReset, TownRefusal::FightOpen, TownRefusal::EventOpen], true)) {
    $bodyHtml .= $view->render('partials/notice', ['kind' => 'alert', 'text' => $blocked->message($reset)]);
}
$bodyHtml .= $view->render('partials/voice', [
    'id' => 'medic-title',
    'headingLevel' => 2,
    'title' => 'Medic',
    'speaker' => $speaker,
    'line' => $line,
    'art' => 'portrait-reyes',
]);

if ($healed !== null) {
    $bodyHtml .= '<section class="aid" aria-labelledby="aid-done-title"><h2 class="label" id="aid-done-title">Healed</h2>'
        . $view->render('partials/stats', ['stats' => [
            ['label' => 'Health', 'value' => sprintf('%+d', $healed->health), 'class' => 'readout text-player'],
            ['label' => 'Supplies', 'value' => sprintf('%+d', -$healed->cost), 'class' => 'readout text-loot'],
        ]])
        . '<p>' . e($paidFrom($healed)) . '</p></section>';
} elseif ($blocked === null) {
    $bodyHtml .= '<section class="aid" aria-labelledby="aid-heal-title"><h2 class="label" id="aid-heal-title">The heal</h2>'
        . $view->render('partials/stats', ['stats' => [
            ['label' => 'Health back', 'value' => sprintf('+%d', $quote->health), 'class' => 'readout text-player'],
            ['label' => 'Cost in supplies', 'value' => (string) $quote->cost, 'class' => 'readout text-loot'],
        ]])
        . '<p>' . e($paidFrom($quote)) . '</p>'
        . ($quote->isPartial() ? '<p>' . e(sprintf('Your supplies reach %d of the %d health you are missing.', $quote->health, $quote->missing)) . '</p>' : '')
        . '</section>';
}

$actions = [
    $blocked === null
        ? [
            'label' => $quote->isPartial() ? 'Heal' : 'Heal to full',
            'post' => '/aid-station/heal',
            'fields' => ['carried' => (string) $state->supplies, 'stashed' => (string) $state->stashed, 'cost' => (string) $quote->cost],
            'note' => $quote->cost === 0 ? sprintf('+%d health, no cost', $quote->health) : sprintf('+%d health for %d supplies', $quote->health, $quote->cost),
            'primary' => true,
        ]
        : ['label' => 'Heal', 'disabled' => true, 'note' => $blocked->note()],
];
if (!$state->outUntilReset) {
    $actions[] = ['label' => 'Patrol', 'href' => '/patrol'];
}
$actions[] = ['label' => 'Town', 'href' => '/town', 'primary' => $blocked !== null];
?>
<?= $view->scene([
    'kicker' => 'Town',
    'heading' => 'Aid station',
    'art' => 'scene-aid-station',
    'artAlt' => 'An aid station in a storefront: cots under a hanging lamp and a red cross on the wall.',
    'hud' => ['Live', 'Feed 03', 'Aid station', $feedTime . ' ' . $feedZone],
    'live' => true,
    'paragraphs' => [$walkIn],
    'bodyHtml' => $bodyHtml,
    'actions' => $actions,
]) ?>
