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

use FreeCountry\Game\Patrol\Refusal;
use FreeCountry\Game\Town\TownRefusal;
use FreeCountry\View\Hud;

// One big button or tile: a link, a form that posts, or a button that's off and says why.
$button = static function (array $b, string $class, string $index = '') use ($view): string {
    $note = $b['note'] ?? '';
    $inner = ($index === '' ? '' : '<span class="btn__index" aria-hidden="true">' . e($index) . '</span>')
        . '<span class="btn__label"><span>' . e($b['label']) . '</span>' . ($note === '' ? '' : '<span class="btn__note">' . e($note) . '</span>') . '</span>';
    $class = 'btn ' . $class . (($b['primary'] ?? false) ? ' btn--primary' : '');
    if (isset($b['href'])) {
        return '<a class="' . e($class) . '" href="' . e($b['href']) . '">' . $inner . '</a>';
    }
    if ($b['disabled'] ?? false) {
        return '<button class="' . e($class) . '" type="button" aria-disabled="true">' . $inner . '</button>';
    }
    $fields = $view->csrfField();
    foreach ($b['fields'] ?? [] as $name => $value) {
        $fields .= '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }

    return '<form method="post" action="' . e($b['post']) . '">' . $fields . '<button class="' . e($class) . '" type="submit">' . $inner . '</button></form>';
};

$run = $orders['run'];
$runReady = $run !== null && !($run['disabled'] ?? false);
$due = $orders['due'];
$harlanLeads = $due !== null && $due['note'] === null;
// Rust marks the thing to do next. Patrol gives it up only when no patrol can go out.
$patrolOff = in_array($blocked, [Refusal::BriefingWaiting, Refusal::OutUntilReset, Refusal::NoPatrolsLeft, Refusal::NoHealth, Refusal::RunOpen, Refusal::BossGearWaiting, Refusal::NightFirst], true);
$stashOff = $stashBlocked ?? ($state->supplies > 0 ? null : TownRefusal::NothingToStash);
$hud = ['Live', 'Feed 01', 'Columbus IN', $feedTime . ' ' . $feedZone];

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
$waitsHtml = '';
foreach ($waits as $wait) {
    $waitsHtml .= $button($wait, 'btn--compact');
}
ob_start();
?>
<section class="panel says" aria-labelledby="orders-title">
  <div class="panel__head">
    <h2 class="label" id="orders-title">Standing orders</h2>
    <p class="label says__who"><?= e($orders['speaker']) ?></p>
  </div>
  <div class="panel__body says__body">
    <?= $view->art('portrait-harlan', '', 'dialogue__portrait') ?>
    <div class="says__words">
<?php if ($orders['current'] !== null): ?>
      <p><span class="badge">Current order</span> <?= e($orders['current']) ?></p>
<?php endif ?>
<?php if ($due === null): ?>
      <p><?= e($orders['standing']) ?></p>
<?php endif ?>
<?php if ($waitsHtml !== ''): ?>
      <div class="says__buttons"><?= $waitsHtml ?></div>
<?php endif ?>
    </div>
  </div>
</section>
<?php $ordersHtml = (string) ob_get_clean(); ?>
<div class="scr">
  <header class="scr__view">
    <figure class="feed">
      <?= $view->art($art, $artAlt, 'feed__art') ?>
      <div class="feed__hud" aria-hidden="true">
        <span class="feed__chip"><span class="feed__rec"></span><?= e($hud[0]) ?></span>
        <span class="feed__chip"><?= e($hud[1]) ?></span>
        <span class="scr__chips"><span class="feed__chip"><?= e($hud[2]) ?></span><span class="feed__chip"><?= e($hud[3]) ?></span></span>
      </div>
    </figure>
    <h1 class="scr__title">Town</h1>
  </header>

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
      <?= $button(['label' => 'Patrol', 'href' => '/patrol', 'primary' => !$patrolOff, 'note' => $blocked === null ? sprintf('%d left today', $state->patrolsLeft) : $blocked->note()], 'scr__patrol', '01') ?>
<?php if ($run !== null && $runReady): ?>
      <?= $button($due === null ? $run : ['primary' => false] + $run, 'scr__run') ?>
<?php endif ?>
      <?= $button(['label' => 'Aid station', 'href' => '/aid-station', 'note' => match (true) {
          $aidBlocked !== null => $aidBlocked->note(),
          $heal->cost === 0 => sprintf('+%d health, no cost', $heal->health),
          default => sprintf('+%d health for %d supplies', $heal->health, $heal->cost),
      }], 'tile', '02') ?>
      <?= $button(['label' => 'Scavenger', 'href' => '/shop', 'note' => 'Dutch buys and sells gear'], 'tile', '03') ?>
      <div class="haul">
        <p class="haul__box"><span class="readout text-loot"><?= e(Hud::pad($state->supplies)) ?></span> <span class="haul__what">Supplies carried</span></p>
        <?= $button($stashOff === null
            ? ['label' => 'Stash all', 'note' => sprintf('%d supplies into the stash', $state->supplies), 'post' => '/safehouse/stash-all', 'fields' => ['carried' => (string) $state->supplies, 'stashed' => (string) $state->stashed, 'back' => 'town']]
            : ['label' => 'Stash all', 'note' => $stashOff->note(), 'disabled' => true], 'haul__move') ?>
        <p class="haul__box"><span class="readout text-loot"><?= e(Hud::pad($state->stashed)) ?></span> <span class="haul__what">Supplies stashed</span></p>
      </div>
      <?= $button(['label' => $board['name'], 'href' => '/safehouse#board', 'note' => sprintf('%d of %d jobs done today', $board['done'], $board['jobs'])], 'scr__board') ?>
    </div>
  </div>

  <div class="scr__voices story">
<?php if (!$harlanLeads): ?>
    <?= $ordersHtml ?>
<?php endif ?>
    <section class="panel says" aria-labelledby="loudspeaker-title">
      <div class="panel__head">
        <h2 class="label" id="loudspeaker-title"><?= e($broadcast['title']) ?></h2>
        <p class="label says__who"><?= e($broadcast['speaker']) ?></p>
      </div>
      <div class="panel__body says__body">
        <?= $view->art($broadcast['art'], '', 'dialogue__portrait') ?>
        <div class="says__words"><p><?= e($broadcast['line']) ?></p></div>
      </div>
    </section>
<?php if ($devTools): ?>
    <?= $view->render('partials/notice', ['kind' => 'info', 'text' => 'Development only: the dev tools are open to admins.']) ?>
    <p><a class="btn" href="/dev/tools">Dev tools</a></p>
<?php endif ?>
  </div>

  <div class="scr__out">
    <?= $button(['label' => 'Log out', 'post' => '/logout'], 'btn--compact', '04') ?>
  </div>
</div>
