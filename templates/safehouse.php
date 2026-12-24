<?php

declare(strict_types=1);

/**
 * The safehouse: the Radio net button under the picture, with the number of new replies
 * (decision 86), then the stash, to stash everything carried, stash an amount or take an amount
 * out. Under them the board with the day's jobs, the second winds the player holds, Harlan's corner:
 * every briefing the player has had, to replay with no second drop, and every intel line they have
 * found, in order. A desktop puts the board, the second winds and the corner side by side.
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
use FreeCountry\View\Hud;

$shown = ['carried' => (string) $state->supplies, 'stashed' => (string) $state->stashed];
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
<div class="scr scr--house">
  <?= $view->render('partials/view', ['title' => 'Safehouse', 'art' => 'scene-safehouse', 'alt' => 'A boarded-up basement with a cot, a radio set and crates stacked against the wall.', 'left' => ['Live', 'Your stash'], 'feed' => 'Feed 04', 'right' => ['Safehouse', $feedTime . ' ' . $feedZone], 'live' => false, 'tall' => false, 'spoken' => 'Your stash']) ?>
  <div class="scr__day">
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
<?php if ($boardNews !== null): ?>
    <?= $view->render('partials/board-news', $boardNews) ?>
<?php endif ?>
    <?= $view->render('partials/net-button') ?>
<?php if ($blocked !== null): ?>
    <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => $blocked->message($reset)]) ?>
<?php endif ?>
    <div class="haul">
      <p class="haul__box"><span class="readout text-loot"><?= e(Hud::pad($state->supplies)) ?></span> <span class="haul__what">Supplies carried</span></p>
      <?= $view->render('partials/button', ['b' => $stashAll, 'class' => 'haul__move', 'index' => '']) ?>
      <p class="haul__box"><span class="readout text-loot"><?= e(Hud::pad($state->stashed)) ?></span> <span class="haul__what">Supplies stashed</span></p>
    </div>
<?php if ($blocked === null): ?>
    <div class="stash">
      <?= $view->render('partials/stash-form', ['id' => 'stash-some', 'title' => 'Stash some', 'action' => '/safehouse/stash', 'label' => 'Supplies to stash', 'help' => sprintf('You carry %d.', $state->supplies), 'button' => 'Stash', 'shown' => $shown, 'refusal' => $state->supplies > 0 ? null : TownRefusal::NothingToStash]) ?>
      <?= $view->render('partials/stash-form', ['id' => 'take-out', 'title' => 'Take some out', 'action' => '/safehouse/take-out', 'label' => 'Supplies to take out', 'help' => sprintf('Your stash holds %d.', $state->stashed), 'button' => 'Take out', 'shown' => $shown, 'refusal' => $state->stashed > 0 ? null : TownRefusal::NothingStashed]) ?>
    </div>
<?php endif ?>
  </div>
  <div class="house">
    <?= $view->render('partials/board', $board) ?>
    <div class="house__more">
      <?= $view->render('partials/second-winds-held', $winds) ?>
      <?= $view->render('partials/harlans-corner', ['briefingsHad' => $briefingsHad, 'firstBriefingLevel' => $firstBriefingLevel, 'replays' => $replays]) ?>
    </div>
    <?= $view->render('partials/intel-list', ['intel' => $intel]) ?>
  </div>
  <div class="scr__foot">
    <div class="scr__after">
      <p class="aside">What you stash stays here. A loss takes only what you carry.</p>
      <p class="aside">The aid station takes what you carry first, then what you stashed.</p>
      <p class="aside"><?= e($walkIn) ?></p>
    </div>
    <div class="scr__after">
      <?= $view->render('partials/gauges', ['state' => $state]) ?>
      <p class="clock"><span class="label">New day at <?= e($resetTime) ?> <?= e($resetZone) ?></span> <span class="readout"><span data-countdown="<?= e($secondsLeft) ?>" aria-hidden="true"><?= e(Hud::countdown($secondsLeft)) ?></span><span class="sr-only"><?= e(Hud::duration($secondsLeft)) ?> left</span></span></p>
      <?= $view->render('partials/button', ['b' => ['label' => 'Town', 'href' => '/town', 'primary' => !isset($stashAll['post'])], 'class' => '', 'index' => '01']) ?>
    </div>
  </div>
</div>
