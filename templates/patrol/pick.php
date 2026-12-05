<?php

declare(strict_types=1);

/**
 * The patrol screen between patrols: pick a risk, or read why there is no patrol now.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var int $serial The latest patrol's serial, 0 before the first. The forms carry it.
 * @var \FreeCountry\Game\Patrol\Refusal|null $blocked Why no patrol can start now.
 * @var array{kind: string, text: string}|null $flash
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var string $feedTime
 * @var string $feedZone
 */

use FreeCountry\Game\Patrol\Refusal;
use FreeCountry\Game\Patrol\Risk;

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
$bodyHtml .= $view->render('partials/status', [
    'state' => $state,
    'resetTime' => $resetTime,
    'resetZone' => $resetZone,
    'secondsLeft' => $secondsLeft,
]);
if ($blocked !== null) {
    $bodyHtml .= $view->render('partials/notice', [
        'kind' => 'alert',
        'text' => $blocked->message($resetTime . ' ' . $resetZone),
    ]);
}

$actions = [];
foreach (Risk::cases() as $risk) {
    $actions[] = $blocked === null
        ? [
            'label' => $risk->label(),
            'post' => '/patrol',
            'fields' => ['risk' => $risk->value, 'patrol' => (string) $serial],
            'note' => $risk->note(),
            'primary' => $risk === Risk::Patrol,
        ]
        : ['label' => $risk->label(), 'disabled' => true, 'note' => $blocked->note()];
}
$actions[] = $blocked === Refusal::DropWaiting
    ? ['label' => 'Your drop', 'href' => '/patrol/result', 'primary' => true]
    : ['label' => 'Town', 'href' => '/town', 'primary' => $blocked !== null];
?>
<?= $view->scene([
    'kicker' => 'Patrol',
    'heading' => 'Pick your risk',
    'art' => 'scene-patrol',
    'artAlt' => 'A county road at night, power lines running to the horizon.',
    'hud' => ['Live', 'Feed 02', 'Columbus IN', $feedTime . ' ' . $feedZone],
    'live' => true,
    'bodyHtml' => $bodyHtml,
    'actions' => $actions,
]) ?>
