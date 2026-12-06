<?php

declare(strict_types=1);

/**
 * The town: the player's day at a glance with Stash all under it, the way to the safehouse board
 * with how many of the day's jobs are done, Harlan's orders and Starikov's loudspeaker line for the
 * game day, and the ways out: patrol, the aid station and Dutch's shop, the scavenger. While the
 * player is out until 0400, the second wind's button, if they hold one. The art and the voices
 * follow the player's story: after Bakalar, and once Columbus is free.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Account\Player $player
 * @var \FreeCountry\Game\PlayerState $state
 * @var \FreeCountry\Game\Patrol\Refusal|null $blocked Why no new patrol can start now, if so.
 * @var \FreeCountry\Game\Heal $heal What a heal at the aid station would do now.
 * @var \FreeCountry\Game\Town\TownRefusal|null $aidBlocked Why no heal can happen now, if so.
 * @var \FreeCountry\Game\Town\TownRefusal|null $stashBlocked Why nothing can be stashed now, if so.
 * @var array{kind: string, text: string}|null $flash
 * @var array{speaker: string, standing: string, current: string|null, due: array{story: int, briefing: int, note: string|null}|null, run: array{label: string, href?: string, post?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}|null, closing: string|null} $orders
 *     Harlan's panel. See partials/orders.php.
 * @var array{title: string, speaker: string, line: string, art: string} $broadcast The loudspeaker line for the
 *     game day, or the freed town's line.
 * @var string $art The town's art: it changes after each boss.
 * @var string $artAlt
 * @var array{name: string, done: int, jobs: int} $board The safehouse board's name and how many of the
 *     day's jobs are done. See partials/board-link.php.
 * @var array{name: string, jobs: list<array{line: string, done: string, pay: int}>, pay: int, wind: string|null}|null $boardNews
 *     What Stash all just did on the board, if anything. See partials/board-news.php.
 * @var array{name: string, held: int, most: int, line: string|null, health: int, day: string, back: string}|null $wind
 *     The second wind, while out until 0400. See partials/second-wind.php.
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var bool $devTools Show the link to the dev tools. Only for admins, only in development.
 * @var string $feedTime
 * @var string $feedZone
 */

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
if ($boardNews !== null) {
    $bodyHtml .= $view->render('partials/board-news', $boardNews);
}
$bodyHtml .= $view->render('partials/status', [
    'state' => $state,
    'resetTime' => $resetTime,
    'resetZone' => $resetZone,
    'secondsLeft' => $secondsLeft,
]);
$bodyHtml .= $view->render('partials/stash-all', ['state' => $state, 'blocked' => $stashBlocked]);
$bodyHtml .= $view->render('partials/board-link', $board);

if ($state->outUntilReset) {
    $bodyHtml .= $view->render('partials/notice', [
        'kind' => 'alert',
        'text' => sprintf('Out until %s %s. No patrols until the new day.', $resetTime, $resetZone),
    ]);
}
if ($wind !== null) {
    $bodyHtml .= $view->render('partials/second-wind', $wind);
}

$bodyHtml .= $view->render('partials/orders', $orders);
$bodyHtml .= $view->render('partials/voice', [
    'id' => 'loudspeaker-title',
    'headingLevel' => 2,
    'title' => $broadcast['title'],
    'speaker' => $broadcast['speaker'],
    'line' => $broadcast['line'],
    'art' => $broadcast['art'],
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
    'art' => $art,
    'artAlt' => $artAlt,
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
