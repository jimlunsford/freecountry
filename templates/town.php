<?php

declare(strict_types=1);

/**
 * The town: the player's day at a glance with Stash all under it, Harlan's standing order and
 * Starikov's loudspeaker line for the game day, and the ways out: patrol, the aid station and
 * Dutch's shop, the scavenger.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Account\Player $player
 * @var \FreeCountry\Game\PlayerState $state
 * @var \FreeCountry\Game\Patrol\Refusal|null $blocked Why no new patrol can start now, if so.
 * @var \FreeCountry\Game\Heal $heal What a heal at the aid station would do now.
 * @var \FreeCountry\Game\Town\TownRefusal|null $aidBlocked Why no heal can happen now, if so.
 * @var \FreeCountry\Game\Town\TownRefusal|null $stashBlocked Why nothing can be stashed now, if so.
 * @var array{kind: string, text: string}|null $flash
 * @var array{speaker: string, line: string} $order Harlan's standing order for the game day.
 * @var array{speaker: string, line: string} $broadcast Starikov's loudspeaker line for the game day.
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var bool $devTools Show the link to the dev tools. Only for admins, only in development.
 * @var string $feedTime
 * @var string $feedZone
 */

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
$bodyHtml .= $view->render('partials/status', [
    'state' => $state,
    'resetTime' => $resetTime,
    'resetZone' => $resetZone,
    'secondsLeft' => $secondsLeft,
]);
$bodyHtml .= $view->render('partials/stash-all', ['state' => $state, 'blocked' => $stashBlocked]);

if ($state->outUntilReset) {
    $bodyHtml .= $view->render('partials/notice', [
        'kind' => 'alert',
        'text' => sprintf('Out until %s %s. No patrols until the new day.', $resetTime, $resetZone),
    ]);
}

$bodyHtml .= $view->render('partials/voice', [
    'id' => 'orders-title',
    'headingLevel' => 2,
    'title' => 'Standing orders',
    'speaker' => $order['speaker'],
    'line' => $order['line'],
    'art' => 'portrait-harlan',
]);
$bodyHtml .= $view->render('partials/voice', [
    'id' => 'loudspeaker-title',
    'headingLevel' => 2,
    'title' => 'Loudspeaker',
    'speaker' => $broadcast['speaker'],
    'line' => $broadcast['line'],
    'art' => 'portrait-starikov',
]);

if ($devTools) {
    $bodyHtml .= $view->render('partials/notice', [
        'kind' => 'info',
        'text' => 'Development only: the dev tools are open to admins.',
    ]) . '<p><a class="btn" href="/dev/tools">Dev tools</a></p>';
}
?>
<?= $view->scene([
    'kicker' => $player->name . ', ' . $player->background->label(),
    'heading' => 'Town',
    'art' => 'scene-town',
    'artAlt' => 'A small town at dusk. Smoke rises behind the rooftops.',
    'hud' => ['Live', 'Feed 01', 'Columbus IN', $feedTime . ' ' . $feedZone],
    'live' => true,
    'bodyHtml' => $bodyHtml,
    'actions' => [
        [
            'label' => 'Patrol',
            'href' => '/patrol',
            'primary' => true,
            'note' => $blocked === null ? sprintf('%d left today', $state->patrolsLeft) : $blocked->note(),
        ],
        [
            'label' => 'Aid station',
            'href' => '/aid-station',
            'note' => match (true) {
                $aidBlocked !== null => $aidBlocked->note(),
                $heal->cost === 0 => sprintf('+%d health, no cost', $heal->health),
                default => sprintf('+%d health for %d supplies', $heal->health, $heal->cost),
            },
        ],
        ['label' => 'Scavenger', 'href' => '/shop', 'note' => 'Dutch buys and sells gear'],
        ['label' => 'Log out', 'post' => '/logout'],
    ],
]) ?>
