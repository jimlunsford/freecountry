<?php

declare(strict_types=1);

/**
 * A fight: the enemy's name, role and card line, both health bars, what just happened, the
 * moves, and the whole log under them once it holds more than the last round.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var \FreeCountry\Game\Patrol\Patrol $patrol
 * @var \FreeCountry\Game\Combat\Fight $fight
 * @var string $enemyName
 * @var string $role
 * @var string $card
 * @var list<string> $eventLines The event choice's lines, when an event turned into this fight.
 * @var list<array{time: string, round: int, text: string, values: list<array{text: string, kind: string}>}> $lastRound
 * @var list<array{time: string, round: int, text: string, values: list<array{text: string, kind: string}>}> $log
 * @var list<array{move: \FreeCountry\Game\Combat\Move, allowed: bool, note: string}> $moves
 * @var array{kind: string, text: string}|null $flash
 * @var string $feedTime
 * @var string $feedZone
 */

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
$cardHtml = '<p class="fight__card"><span class="badge badge--threat">' . e($role) . '</span> ' . e($card) . '</p>';
$metersHtml = $view->render('partials/meter', ['label' => 'Your health', 'value' => $state->health, 'max' => $state->maxHealth, 'kind' => 'player'])
    . $view->render('partials/meter', ['label' => $enemyName . ' health', 'value' => $fight->enemyHealth, 'max' => $fight->enemy->health, 'kind' => 'threat']);
$lastHtml = $view->render('partials/log', [
    'label' => $fight->round === 0 ? 'Contact' : 'Round ' . $fight->round,
    'rows' => $lastRound,
]);
$movesHtml = $view->render('partials/moves', ['serial' => $patrol->serial, 'round' => $fight->round, 'moves' => $moves]);
?>
<?= $view->scene([
    'kicker' => $patrol->risk->title() . ', round ' . ($fight->round + 1),
    'heading' => $enemyName,
    'art' => 'enemy-' . $fight->enemyId,
    'artAlt' => $enemyName,
    'hud' => ['Contact', 'Feed 02', 'Round ' . sprintf('%02d', $fight->round + 1), $feedTime . ' ' . $feedZone],
    'live' => true,
    'paragraphs' => $eventLines,
    'bodyHtml' => $bodyHtml . '<div class="fight" id="fight">' . $cardHtml . '<div class="fight__meters">' . $metersHtml . '</div>'
        . '<h2 class="label fight__last-title">' . e($fight->round === 0 ? 'Contact' : 'Last round') . '</h2>' . $lastHtml . '</div>',
    'controlsHtml' => $movesHtml,
]) ?>
<?php if (count($log) > count($lastRound)): ?>
<section class="fight-log" aria-labelledby="fight-log-title">
  <h2 class="label" id="fight-log-title">Combat log</h2>
<?= $view->render('partials/log', ['label' => 'Combat log', 'rows' => $log]) ?>
</section>
<?php endif ?>
