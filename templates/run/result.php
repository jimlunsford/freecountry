<?php

declare(strict_types=1);

/**
 * A boss run's result: a guard fight won with the run still on, or how the run ended. A guard pays
 * nothing, and Next goes on. A loss is the usual loss, with the run's loss line in place of the
 * usual one, and says the next try starts from the first card. A win shows what it paid, the
 * level-up, the boss gear and the second wind it gave. With a full pack, the pack is listed after the
 * buttons, so the player can leave something to make room, and the win waits until the gear is worn
 * or packed. Then Next goes to the win cards. The fight's whole log comes last.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\Story\PlayerRun $run
 * @var \FreeCountry\Game\PlayerState $state
 * @var string $where Where the fight was, on the picture: the run's fight, like "Bakalar, fight 1 of 3", or
 *     the run's name once it is won.
 * @var string $heading
 * @var list<string> $lines The fight's headline. May be empty.
 * @var string $art
 * @var string $artAlt
 * @var string $lossLine The run's loss line. Empty unless the run was lost.
 * @var array{level: int, line: string, growth: \FreeCountry\Game\Growth}|null $levelUp The banner, when the win crossed a mark.
 * @var array{item: \FreeCountry\Game\Gear\GearItem, status: \FreeCountry\Game\Patrol\DropStatus, worn: \FreeCountry\Game\Gear\OwnedItem|null, changes: list<array{label: string, from: string, to: string, change: string, sign: int}>, packFull: bool}|null $gear
 *     The boss gear a win gave.
 * @var \FreeCountry\View\GearText $gearText
 * @var string|null $windLine The second wind the win gave, or the "holding two" line.
 * @var list<array{time: string, round: int, text: string, values: list<array{text: string, kind: string}>, warning: bool}> $log
 * @var array{name: string, jobs: list<array{line: string, done: string, pay: int}>, pay: int, wind: string|null}|null $boardNews
 *     What the fight did on the safehouse board, if anything. See partials/board-news.php.
 * @var array{name: string, held: int, most: int, line: string|null, health: int, day: string, back: string}|null $wind
 *     The second wind, after a loss while out until 0400. See partials/second-wind.php.
 * @var string|null $next After a guard fight: what Next goes to, "card" or "fight". Null once the run ended.
 * @var string|null $wonUrl After a win: the first win card.
 * @var array{kind: string, text: string}|null $flash
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var string $feedTime
 * @var string $feedZone
 */

use FreeCountry\Game\Patrol\DropStatus;
use FreeCountry\Game\Story\RunStatus;

$won = $run->status === RunStatus::Won;
$lost = $run->status === RunStatus::Lost;
$gearWaiting = $gear !== null && $gear['status'] === DropStatus::Waiting;

$stats = [];
if ($won) {
    $stats[] = ['label' => 'XP', 'value' => sprintf('%+d', $run->changes->xp), 'class' => 'readout'];
    $stats[] = ['label' => 'Supplies', 'value' => sprintf('%+d', $run->changes->supplies), 'class' => 'readout text-loot'];
} elseif ($lost && $run->changes->supplies !== 0) {
    $stats[] = ['label' => 'Supplies', 'value' => sprintf('%+d', $run->changes->supplies), 'class' => 'readout text-loot'];
}

if ($gear !== null && $gearWaiting) {
    // Wear it or Pack it. Wearing puts what was worn in the pack, so both need room. Boss gear
    // can't be left behind (decision 64).
    $item = $gear['item'];
    $fields = ['serial' => (string) $run->serial, 'worn' => (string) ($gear['worn']->id ?? 0)];
    $actions = [
        match (true) {
            !$item->wearableAt($state->level) => ['label' => 'Wear it', 'disabled' => true, 'note' => sprintf('Level %d needed', $item->level)],
            $gear['packFull'] && $gear['worn'] !== null => ['label' => 'Wear it', 'disabled' => true, 'note' => 'Pack is full'],
            default => [
                'label' => 'Wear it',
                'post' => '/run/gear',
                'fields' => $fields + ['take' => 'wear'],
                'note' => $gear['worn'] === null ? '' : 'What you wear now goes in your pack',
                'primary' => true,
            ],
        },
        $gear['packFull']
            ? ['label' => 'Pack it', 'disabled' => true, 'note' => 'Pack is full']
            : [
                'label' => 'Pack it',
                'post' => '/run/gear',
                'fields' => $fields + ['take' => 'pack'],
                'note' => sprintf('%d of %d after', $state->inventory->packCount() + 1, $state->inventory->packSize),
            ],
        ['label' => 'Gear', 'href' => '/gear'],
    ];
} elseif ($next !== null) {
    $actions = [
        [
            'label' => 'Next',
            'post' => '/run/next',
            'fields' => ['serial' => (string) $run->serial, 'step' => (string) $run->step],
            'primary' => true,
            'note' => $next === 'fight' ? 'A fight comes next' : '',
        ],
    ];
} elseif ($won && $wonUrl !== null) {
    $actions = [
        ['label' => 'Next', 'href' => $wonUrl, 'primary' => true],
        ['label' => 'Town', 'href' => '/town'],
    ];
} else {
    $actions = [
        ['label' => 'Aid station', 'href' => '/aid-station', 'primary' => true],
        ['label' => 'Town', 'href' => '/town'],
    ];
}
// Boss gear to decide on comes before the buttons. Packed already, it comes right after them. Your
// health comes before them while the run is on.
$gaugesHtml = $view->render('partials/gauges', ['state' => $state]);
if ($won) {
    $gaugesHtml .= '<p class="aside">' . e($state->isTopLevel() ? 'Top level. Your XP keeps counting.' : sprintf('%d XP to level %d.', $state->xpToNextLevel(), $state->level + 1)) . '</p>';
}
$gearHtml = $gear === null ? '' : $view->render('partials/drop', ['item' => $gear['item'], 'status' => $gear['status'], 'changes' => $gear['changes'], 'text' => $gearText, 'title' => 'Boss gear']);
?>
<div class="scr">
  <?= $view->render('partials/view', ['title' => $heading, 'art' => $art, 'alt' => $artAlt, 'left' => ['Contact over', $where], 'feed' => 'Feed 02', 'right' => ['Columbus IN', $feedTime . ' ' . $feedZone], 'live' => false, 'tall' => false, 'spoken' => $where]) ?>
  <div class="scr__day">
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
    <div class="tells">
<?php foreach ($lines as $line): ?>
      <p><?= e($line) ?></p>
<?php endforeach ?>
<?php if ($next !== null): ?>
      <p>Guards pay nothing. Your health carries into the next fight.</p>
<?php endif ?>
    </div>
<?php if ($levelUp !== null): ?>
    <?= $view->render('partials/level-up', $levelUp) ?>
<?php endif ?>
<?php if ($stats !== []): ?>
    <?= $view->render('partials/sums', ['stats' => $stats]) ?>
<?php endif ?>
<?php if ($lossLine !== ''): ?>
    <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => $lossLine]) ?>
    <p class="aside">The run is over. The next try starts from the first card.</p>
<?php endif ?>
<?php if ($wind !== null): ?>
    <?= $view->render('partials/second-wind', $wind) ?>
<?php endif ?>
<?php if ($gearWaiting): ?>
    <?= $gearHtml ?>
<?php endif ?>
<?php if ($next !== null): ?>
    <?= $gaugesHtml ?>
<?php endif ?>
    <div class="scr__go scr__go--snug">
<?php foreach ($actions as $number => $action): ?>
      <?= $view->render('partials/button', ['b' => $action, 'class' => $number === 0 ? 'scr__lead' : ($gearWaiting && $number === 1 ? 'tile' : ($gearWaiting ? 'tile' : 'btn--compact scr__wide')), 'index' => sprintf('%02d', $number + 1)]) ?>
<?php endforeach ?>
    </div>
<?php if (!$gearWaiting): ?>
    <?= $gearHtml ?>
<?php endif ?>
  </div>
  <div class="scr__voices">
<?php if ($gearWaiting && $gear['packFull']): ?>
    <?= $view->render('partials/make-room', ['inventory' => $state->inventory, 'text' => $gearText, 'back' => 'run']) ?>
<?php endif ?>
<?php if ($windLine !== null): ?>
    <?= $view->render('partials/notice', ['kind' => 'done', 'text' => $windLine]) ?>
<?php endif ?>
<?php if ($boardNews !== null): ?>
    <?= $view->render('partials/board-news', $boardNews) ?>
<?php endif ?>
<?php if ($next === null): ?>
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
