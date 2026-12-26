<?php

declare(strict_types=1);

/**
 * A patrol's result: won, lost, fell back, or how an event ended. What happened and what changed, as
 * numbers, with the level-up or the drop, if there is one, then the way on: the next patrol and the
 * town, or what to do with the drop. After a loss, the second wind's button, if the player holds one.
 * After the buttons, the safehouse jobs it finished and their pay, and a fight's whole log.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\Patrol\Patrol $patrol
 * @var \FreeCountry\Game\PlayerState $state
 * @var string $risk The patrol's risk, on the picture, like "Quiet patrol".
 * @var string|null $enemyName The enemy's name, in a badge in front of the first line. Null for an event.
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
// A drop to decide on, or a loss, comes before your numbers.
$numbersLast = $dropWaiting || $patrol->status === PatrolStatus::Lost;
$gaugesHtml = $view->render('partials/gauges', ['state' => $state]);
if ($patrol->status === PatrolStatus::Won) {
    $gaugesHtml .= '<p class="aside">' . e($state->isTopLevel() ? 'Top level. Your XP keeps counting.' : sprintf('%d XP to level %d.', $state->xpToNextLevel(), $state->level + 1)) . '</p>';
}
?>
<div class="scr">
  <?= $view->render('partials/view', ['title' => $heading, 'art' => $art, 'alt' => $artAlt, 'left' => [$isFight ? 'Contact over' : 'Live', $risk], 'feed' => 'Feed 02', 'right' => ['Columbus IN', $feedTime . ' ' . $feedZone], 'live' => false, 'tall' => !$isFight, 'spoken' => $enemyName === null ? $risk : $risk . ': ' . $enemyName]) ?>
  <div class="scr__day">
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
<?php if ($lines !== []): ?>
    <div class="tells">
<?php foreach ($lines as $number => $line): ?>
      <p><?php if ($number === 0 && $enemyName !== null): ?><span class="badge badge--threat"><?= e($enemyName) ?></span> <?php endif ?><?= e($line) ?></p>
<?php endforeach ?>
    </div>
<?php endif ?>
<?php if ($levelUp !== null): ?>
    <?= $view->render('partials/level-up', $levelUp) ?>
<?php endif ?>
<?php if ($stats !== []): ?>
    <?= $view->render('partials/sums', ['stats' => $stats]) ?>
<?php elseif (!$isFight): ?>
    <p class="aside">Nothing changed.</p>
<?php endif ?>
<?php if ($patrol->status === PatrolStatus::FellBack): ?>
    <p class="aside">No XP. The patrol still counts.</p>
<?php endif ?>
<?php if ($lossLine !== ''): ?>
    <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => $lossLine]) ?>
<?php endif ?>
<?php if ($wind !== null): ?>
    <?= $view->render('partials/second-wind', $wind) ?>
<?php endif ?>
<?php if ($intel !== null): ?>
    <?= $view->render('partials/intel', ['line' => $intel]) ?>
<?php endif ?>
<?php if ($drop !== null): ?>
    <?= $view->render('partials/drop', ['item' => $drop['item'], 'status' => $drop['status'], 'changes' => $drop['changes'], 'text' => $gearText]) ?>
<?php endif ?>
<?php if (!$numbersLast): ?>
    <?= $gaugesHtml ?>
<?php endif ?>
    <div class="scr__go scr__go--snug">
<?php foreach ($actions as $number => $action): ?>
      <?= $view->render('partials/button', ['b' => $action, 'class' => $dropWaiting ? ($number === 0 ? 'scr__lead scr__lead--drop' : ($number === 3 ? 'btn--compact scr__wide' : 'tile')) : ($number === 0 ? 'scr__lead' : 'btn--compact scr__wide'), 'index' => sprintf('%02d', $number + 1)]) ?>
<?php endforeach ?>
    </div>
  </div>
  <div class="scr__voices">
<?php if ($dropWaiting && $drop['packFull']): ?>
    <?= $view->render('partials/make-room', ['inventory' => $state->inventory, 'text' => $gearText, 'back' => 'result']) ?>
<?php endif ?>
<?php if ($boardNews !== null): ?>
    <?= $view->render('partials/board-news', $boardNews) ?>
<?php endif ?>
<?php if ($numbersLast): ?>
    <div class="scr__after"><?= $gaugesHtml ?></div>
<?php endif ?>
    <?= $view->render('partials/tally', ['state' => $state, 'secondsLeft' => $secondsLeft, 'resetTime' => $resetTime, 'resetZone' => $resetZone]) ?>
<?php if ($log !== []): ?>
    <section class="last" aria-labelledby="fight-log-title">
      <h2 class="label" id="fight-log-title">Combat log</h2>
      <?= $view->render('partials/log', ['label' => 'Combat log', 'rows' => $log]) ?>
    </section>
<?php endif ?>
  </div>
</div>
