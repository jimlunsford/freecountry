<?php

declare(strict_types=1);

/**
 * A patrol's result: won, lost, fell back, or how an event ended. What changed, as numbers, the
 * safehouse jobs it finished and their pay, then the way to the next patrol and the town. After a
 * loss, the second wind's button, if the player holds one. A fight's whole log sits under it.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\Patrol\Patrol $patrol
 * @var \FreeCountry\Game\PlayerState $state
 * @var string $kicker
 * @var string $heading
 * @var list<string> $lines The headline, or the event choice's lines. May be empty.
 * @var string $art
 * @var string $artAlt
 * @var string $lossLine The line under every loss. Empty unless the fight was lost.
 * @var list<array{time: string, round: int, text: string, values: list<array{text: string, kind: string}>}> $log Empty for an event.
 * @var \FreeCountry\Game\Patrol\Refusal|null $blocked Why the next patrol can't start now.
 * @var string|null $intel A story event's intel line, which ends every one of its results. Null for
 *     every other patrol.
 * @var array{story: int, briefing: int}|null $briefing Harlan's briefing, when it is what stops the
 *     next patrol: the story's serial and the briefing's number for the form that opens it.
 * @var array{level: int, line: string, growth: \FreeCountry\Game\Growth}|null $levelUp The banner, when the win crossed a mark.
 * @var array{item: \FreeCountry\Game\Gear\GearItem, status: \FreeCountry\Game\Patrol\DropStatus, worn: \FreeCountry\Game\Gear\OwnedItem|null, changes: list<array{label: string, from: string, to: string, change: string, sign: int}>, packFull: bool}|null $drop The win's drop, if it had one.
 * @var \FreeCountry\View\GearText $gearText
 * @var array{name: string, jobs: list<array{line: string, done: string, pay: int}>, pay: int, wind: string|null}|null $boardNews
 *     What the patrol did on the safehouse board, if anything. See partials/board-news.php.
 * @var array{name: string, held: int, most: int, line: string|null, health: int, day: string, back: string}|null $wind
 *     The second wind, after a loss while out until 0400. See partials/second-wind.php.
 * @var array{kind: string, text: string}|null $flash
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var string $feedTime
 * @var string $feedZone
 */

use FreeCountry\Game\Patrol\DropStatus;
use FreeCountry\Game\Patrol\PatrolStatus;

$dropWaiting = $drop !== null && $drop['status'] === DropStatus::Waiting;

$changes = $patrol->changes;
$isFight = $patrol->fight !== null;
$stats = [];
if ($patrol->status === PatrolStatus::Won) {
    $stats[] = ['label' => 'XP', 'value' => sprintf('%+d', $changes->xp), 'class' => 'readout'];
}
if ($changes->supplies !== 0 || $patrol->status === PatrolStatus::Won) {
    $stats[] = ['label' => 'Supplies', 'value' => sprintf('%+d', $changes->supplies), 'class' => 'readout text-loot'];
}
if ($changes->health !== 0) {
    $stats[] = ['label' => 'Health', 'value' => sprintf('%+d', $changes->health), 'class' => $changes->health < 0 ? 'readout text-threat' : 'readout text-player'];
}

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
if ($levelUp !== null) {
    $bodyHtml .= $view->render('partials/level-up', $levelUp);
}
if ($patrol->status === PatrolStatus::FellBack) {
    $bodyHtml .= '<p>No XP. The patrol still counts.</p>';
}
if ($stats !== []) {
    // Three stats fill a row of three. One or two share a row of two, so no box sits empty.
    $bodyHtml .= '<dl class="' . (count($stats) === 3 ? 'stats' : 'stats stats--two') . ' result__stats">';
    foreach ($stats as $stat) {
        $bodyHtml .= '<div class="' . (count($stats) === 1 ? 'stat stat--wide' : 'stat') . '"><dt class="label">' . e($stat['label']) . '</dt><dd class="' . e($stat['class']) . '">' . e($stat['value']) . '</dd></div>';
    }
    $bodyHtml .= '</dl>';
} elseif (!$isFight) {
    $bodyHtml .= '<p>Nothing changed.</p>';
}
if ($patrol->status === PatrolStatus::Won) {
    $bodyHtml .= '<p>' . e($state->isTopLevel()
        ? 'Top level. Your XP keeps counting.'
        : sprintf('%d XP to level %d.', $state->xpToNextLevel(), $state->level + 1)) . '</p>';
}
if ($boardNews !== null) {
    $bodyHtml .= $view->render('partials/board-news', $boardNews);
}
if ($drop !== null) {
    $bodyHtml .= $view->render('partials/drop', [
        'item' => $drop['item'],
        'status' => $drop['status'],
        'changes' => $drop['changes'],
        'packFull' => $drop['packFull'],
        'inventory' => $state->inventory,
        'text' => $gearText,
    ]);
}
if ($lossLine !== '') {
    $bodyHtml .= $view->render('partials/notice', ['kind' => 'alert', 'text' => $lossLine]);
}
if ($wind !== null) {
    $bodyHtml .= $view->render('partials/second-wind', $wind);
}
if ($intel !== null) {
    $bodyHtml .= $view->render('partials/intel', ['line' => $intel]);
}
$bodyHtml .= $view->render('partials/status', [
    'state' => $state,
    'resetTime' => $resetTime,
    'resetZone' => $resetZone,
    'secondsLeft' => $secondsLeft,
]);

if ($drop !== null && $dropWaiting) {
    // Wear it, Pack it or Leave it. Wearing puts what was worn in the pack, so both need room.
    $item = $drop['item'];
    $fields = ['patrol' => (string) $patrol->serial, 'id' => $item->id, 'worn' => (string) ($drop['worn']->id ?? 0)];
    $actions = [
        match (true) {
            !$item->wearableAt($state->level) => ['label' => 'Wear it', 'disabled' => true, 'note' => sprintf('Level %d needed', $item->level)],
            $drop['packFull'] && $drop['worn'] !== null => ['label' => 'Wear it', 'disabled' => true, 'note' => 'Pack is full'],
            default => [
                'label' => 'Wear it',
                'post' => '/gear/drop',
                'fields' => $fields + ['take' => 'wear'],
                'note' => $drop['worn'] === null ? '' : 'What you wear now goes in your pack',
                'primary' => true,
            ],
        },
        $drop['packFull']
            ? ['label' => 'Pack it', 'disabled' => true, 'note' => 'Pack is full']
            : [
                'label' => 'Pack it',
                'post' => '/gear/drop',
                'fields' => $fields + ['take' => 'pack'],
                'note' => sprintf('%d of %d after', $state->inventory->packCount() + 1, $state->inventory->packSize),
            ],
        ['label' => 'Leave it', 'post' => '/gear/drop', 'fields' => $fields + ['take' => 'leave'], 'note' => 'Gone for good'],
        ['label' => 'Gear', 'href' => '/gear'],
    ];
} elseif ($patrol->status === PatrolStatus::Lost) {
    $actions = [
        ['label' => 'Aid station', 'href' => '/aid-station', 'primary' => true],
        ['label' => 'Town', 'href' => '/town'],
    ];
} elseif ($briefing !== null) {
    $actions = [
        [
            'label' => 'Harlan wants to see you.',
            'post' => '/briefing',
            'fields' => ['story' => (string) $briefing['story'], 'briefing' => (string) $briefing['briefing']],
            'note' => 'Before the next patrol',
            'primary' => true,
        ],
        ['label' => 'Town', 'href' => '/town'],
    ];
} else {
    $actions = [
        $blocked === null
            ? ['label' => 'Next patrol', 'href' => '/patrol', 'primary' => true]
            : ['label' => 'Next patrol', 'disabled' => true, 'note' => $blocked->note()],
        ['label' => 'Town', 'href' => '/town', 'primary' => $blocked !== null],
    ];
}
?>
<?= $view->scene([
    'kicker' => $kicker,
    'heading' => $heading,
    'art' => $art,
    'artAlt' => $artAlt,
    'hud' => [$isFight ? 'Contact over' : 'Live', 'Feed 02', 'Columbus IN', $feedTime . ' ' . $feedZone],
    'paragraphs' => $lines,
    'bodyHtml' => $bodyHtml,
    'actions' => $actions,
]) ?>
<?php if ($log !== []): ?>
<section class="fight-log" aria-labelledby="fight-log-title">
  <h2 class="label" id="fight-log-title">Combat log</h2>
<?= $view->render('partials/log', ['label' => 'Combat log', 'rows' => $log]) ?>
</section>
<?php endif ?>
