<?php

declare(strict_types=1);

/**
 * The town. What the player can do comes before what they read: their day at a glance, then patrol,
 * the boss run once one is ready, the aid station, Dutch's shop, Stash all and the safehouse board,
 * with how many of the day's jobs are done. Then the voices: Harlan's orders and the loudspeaker's
 * line for the game day. While Harlan has a briefing for the player, his panel comes first, over
 * Patrol. While the player is out until 0400, the second wind's button shows, if they hold one. The
 * art and the voices follow the player's story: after Bakalar, and once Columbus is free.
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
 *     Harlan's panel. speaker: who speaks, from the content. standing: the standing order for the game
 *     day. current: the current order, from the last briefing the player had or the Bakalar win, or
 *     null before the first briefing. due: the briefing that is due, with the story's serial and the
 *     briefing's number for its form, and in note why it can't open now, if so, or null. run: the boss
 *     button, ready, back to a run that is on, or off with what it waits on, or null when there is
 *     none to show. closing: the closing card's label once Columbus is free, or null.
 * @var array{title: string, speaker: string, line: string, art: string} $broadcast The loudspeaker line for the
 *     game day, or the freed town's line.
 * @var string $art The town's art: it changes after each boss.
 * @var string $artAlt
 * @var array{name: string, done: int, jobs: int} $board The safehouse board: its name, from the content, how
 *     many of the day's jobs are done, and how many it holds.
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

use FreeCountry\Game\Patrol\Refusal;
use FreeCountry\View\Hud;

$run = $orders['run'];
$runReady = $run !== null && !($run['disabled'] ?? false);
$due = $orders['due'];
$harlanLeads = $due !== null && $due['note'] === null;
// Rust marks the thing to do next. Patrol gives it up only when no patrol can go out.
$patrolOff = in_array($blocked, [Refusal::BriefingWaiting, Refusal::OutUntilReset, Refusal::NoPatrolsLeft, Refusal::NoHealth, Refusal::RunOpen, Refusal::BossGearWaiting, Refusal::NightFirst], true);

// Harlan's panel. It leads the day while he has a briefing for the player, and sits with the loudspeaker otherwise.
$waits = [];
if ($due !== null) {
    $waits[] = $due['note'] === null
        ? ['label' => 'Harlan wants to see you.', 'post' => '/briefing', 'fields' => ['story' => (string) $due['story'], 'briefing' => (string) $due['briefing']], 'primary' => true]
        : ['label' => 'Harlan wants to see you.', 'disabled' => true, 'note' => $due['note']];
}
if ($run !== null && !$runReady) {
    $waits[] = $run;
}
if ($orders['closing'] !== null) {
    $waits[] = ['label' => $orders['closing'], 'disabled' => true, 'note' => 'Soon'];
}
$ordersHtml = $view->render('partials/voice', [
    'id' => 'orders-title',
    'headingLevel' => 2,
    'title' => 'Standing orders',
    'speaker' => $orders['speaker'],
    'line' => $due === null ? $orders['standing'] : '',
    'art' => 'portrait-harlan',
    'order' => $orders['current'],
    'buttons' => $waits,
]);
?>
<div class="scr">
  <?= $view->render('partials/view', ['title' => 'Town', 'art' => $art, 'alt' => $artAlt, 'left' => ['Live'], 'feed' => 'Feed 01', 'right' => ['Columbus IN', $feedTime . ' ' . $feedZone], 'live' => true, 'tall' => false, 'plain' => true, 'spoken' => '']) ?>

  <div class="scr__day">
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
<?php if ($boardNews !== null): ?>
    <?= $view->render('partials/board-news', $boardNews) ?>
<?php endif ?>

    <section class="scr__status" aria-label="Your day">
      <div class="you">
        <?= $view->art('portrait-player-' . $player->background->value, '', 'you__portrait') ?>
        <p class="you__name"><?= e($player->name) ?><span class="sr-only">,</span> <span class="you__background"><?= e($player->background->label()) ?></span></p>
        <p class="you__clock"><span class="readout"><span data-countdown="<?= e($secondsLeft) ?>" aria-hidden="true"><?= e(Hud::countdown($secondsLeft)) ?></span><span class="sr-only"><?= e(Hud::duration($secondsLeft)) ?> left</span></span> <span class="you__reset">New day at <?= e($resetTime) ?> <?= e($resetZone) ?></span></p>
      </div>
      <div class="gauges">
        <?= $view->render('partials/meter', ['label' => 'Health', 'value' => $state->health, 'max' => $state->maxHealth, 'kind' => 'player']) ?>
        <?= $view->render('partials/level', ['state' => $state]) ?>
        <?= $view->render('partials/meter', ['label' => 'Patrols left', 'value' => $state->patrolsLeft, 'max' => $state->patrolsPerDay, 'kind' => 'neutral']) ?>
      </div>
    </section>

<?php if ($state->outUntilReset): ?>
    <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => sprintf('Out until %s %s. No patrols until the new day.', $resetTime, $resetZone)]) ?>
<?php endif ?>
<?php if ($wind !== null): ?>
    <?= $view->render('partials/second-wind', $wind) ?>
<?php endif ?>
<?php if ($harlanLeads): ?>
    <?= $ordersHtml ?>
<?php endif ?>

    <div class="scr__go">
      <?= $view->render('partials/button', ['b' => ['label' => 'Patrol', 'href' => '/patrol', 'primary' => !$patrolOff, 'note' => $blocked === null ? sprintf('%d left today', $state->patrolsLeft) : $blocked->note()], 'class' => 'scr__patrol', 'index' => '01']) ?>
<?php if ($run !== null && $runReady): ?>
      <?= $view->render('partials/button', ['b' => $due === null ? $run : ['primary' => false] + $run, 'class' => 'scr__run', 'index' => '']) ?>
<?php endif ?>
      <?= $view->render('partials/button', ['b' => ['label' => 'Aid station', 'href' => '/aid-station', 'note' => match (true) {
          $aidBlocked !== null => $aidBlocked->note(),
          $heal->cost === 0 => sprintf('+%d health, no cost', $heal->health),
          default => sprintf('+%d health for %d supplies', $heal->health, $heal->cost),
      }], 'class' => 'tile', 'index' => '02']) ?>
      <?= $view->render('partials/button', ['b' => ['label' => 'Scavenger', 'href' => '/shop', 'note' => 'Dutch buys and sells gear'], 'class' => 'tile', 'index' => '03']) ?>
      <?= $view->render('partials/haul', ['state' => $state, 'blocked' => $stashBlocked, 'back' => 'town', 'lead' => false]) ?>
      <?= $view->render('partials/button', ['b' => ['label' => $board['name'], 'href' => '/safehouse#board', 'note' => sprintf('%d of %d jobs done today', $board['done'], $board['jobs'])], 'class' => 'scr__board', 'index' => '']) ?>
    </div>
  </div>

  <div class="scr__voices story">
<?php if (!$harlanLeads): ?>
    <?= $ordersHtml ?>
<?php endif ?>
    <?= $view->render('partials/voice', ['id' => 'loudspeaker-title', 'headingLevel' => 2, 'title' => $broadcast['title'], 'speaker' => $broadcast['speaker'], 'line' => $broadcast['line'], 'art' => $broadcast['art']]) ?>
<?php if ($devTools): ?>
    <?= $view->render('partials/notice', ['kind' => 'info', 'text' => 'Development only: the dev tools are open to admins.']) ?>
    <p><a class="btn" href="/dev/tools">Dev tools</a></p>
<?php endif ?>
  </div>

  <div class="scr__out">
    <?= $view->render('partials/button', ['b' => ['label' => 'Log out', 'post' => '/logout'], 'class' => 'btn--compact', 'index' => '04']) ?>
  </div>
</div>
