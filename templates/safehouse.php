<?php

declare(strict_types=1);

/**
 * The safehouse: the Radio net button under the status strip, with the number of new replies
 * (decision 86), then the stash, to stash an amount, take an amount out, or stash everything
 * carried. Under it the board with the day's jobs, and the second winds the player holds. Then
 * Harlan's corner: every briefing the player has had, to replay with no second drop, and every intel
 * line they have found, in order.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var string $walkIn The safehouse's opening line, from the content.
 * @var \FreeCountry\Game\Town\TownRefusal|null $blocked Why nothing can move now: a fight or an event is open.
 * @var string $reset The next daily reset, like "0400 EST".
 * @var int $briefingsHad How many of Harlan's briefings the player has had.
 * @var int $firstBriefingLevel The level of Harlan's first briefing.
 * @var list<array{label: string, href: string, note: string}> $replays The win scenes and the closing card, to replay.
 * @var list<string> $intel Every intel line the player has found, in the order they found them.
 * @var array{name: string, line: string, jobs: list<array{line: string, progress: int, count: int, pay: int, done: bool}>, reset: string} $board
 *     The day's board. See partials/board.php.
 * @var array{name: string, jobs: list<array{line: string, done: string, pay: int}>, pay: int, wind: string|null}|null $boardNews
 *     What the last stash move did on the board, or null.
 * @var array{name: string, card: string, held: int, most: int, fullBoards: int, every: int} $winds
 *     The second winds held. See partials/second-winds-held.php.
 * @var array{kind: string, text: string}|null $flash
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var string $feedTime
 * @var string $feedZone
 */

use FreeCountry\Game\Town\TownRefusal;

$shown = ['carried' => (string) $state->supplies, 'stashed' => (string) $state->stashed];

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
$bodyHtml .= $view->render('partials/net-button');
if ($blocked !== null) {
    $bodyHtml .= $view->render('partials/notice', ['kind' => 'alert', 'text' => $blocked->message($reset)]);
} else {
    $bodyHtml .= '<div class="stash">'
        . $view->render('partials/stash-form', [
            'id' => 'stash-some',
            'title' => 'Stash some',
            'action' => '/safehouse/stash',
            'label' => 'Supplies to stash',
            'help' => sprintf('You carry %d.', $state->supplies),
            'button' => 'Stash',
            'shown' => $shown,
            'refusal' => $state->supplies > 0 ? null : TownRefusal::NothingToStash,
        ])
        . $view->render('partials/stash-form', [
            'id' => 'take-out',
            'title' => 'Take some out',
            'action' => '/safehouse/take-out',
            'label' => 'Supplies to take out',
            'help' => sprintf('Your stash holds %d.', $state->stashed),
            'button' => 'Take out',
            'shown' => $shown,
            'refusal' => $state->stashed > 0 ? null : TownRefusal::NothingStashed,
        ])
        . '</div>';
}

$bodyHtml .= $view->render('partials/board', $board);
$bodyHtml .= $view->render('partials/second-winds-held', $winds);
$bodyHtml .= $view->render('partials/harlans-corner', [
    'briefingsHad' => $briefingsHad,
    'firstBriefingLevel' => $firstBriefingLevel,
    'replays' => $replays,
    'intel' => $intel,
]);

$stashAll = match (true) {
    $blocked !== null => ['label' => 'Stash all', 'disabled' => true, 'note' => $blocked->note()],
    $state->supplies <= 0 => ['label' => 'Stash all', 'disabled' => true, 'note' => TownRefusal::NothingToStash->note()],
    default => [
        'label' => 'Stash all',
        'post' => '/safehouse/stash-all',
        'fields' => $shown + ['back' => 'safehouse'],
        'note' => sprintf('%d supplies into the stash', $state->supplies),
        'primary' => true,
    ],
};
?>
<?= $view->scene([
    'kicker' => 'Your stash',
    'heading' => 'Safehouse',
    'art' => 'scene-safehouse',
    'artAlt' => 'A boarded-up basement with a cot, a radio set and crates stacked against the wall.',
    'hud' => ['Live', 'Feed 04', 'Safehouse', $feedTime . ' ' . $feedZone],
    'paragraphs' => [
        $walkIn,
        'What you stash stays here. A loss takes only what you carry.',
        'The aid station takes what you carry first, then what you stashed.',
    ],
    'bodyHtml' => $bodyHtml,
    'actions' => [
        $stashAll,
        ['label' => 'Town', 'href' => '/town', 'primary' => !isset($stashAll['post'])],
    ],
]) ?>
