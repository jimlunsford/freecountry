<?php

declare(strict_types=1);

/**
 * The dev tools. Development only and admins only: in production this page doesn't exist.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var \FreeCountry\Game\Patrol\Patrol|null $patrol The player's latest patrol, open or finished.
 * @var string $clockDay The game day by the clock.
 * @var int $daysAhead How many days the player's game day runs ahead of the clock.
 * @var int $maxLevel
 * @var int $minutesToFull Natural healing's minutes from empty to full.
 * @var bool $fightOpen
 * @var string $resetTime The daily reset, like "0400".
 * @var array<string, list<array{id: string, label: string}>> $items Every gear item for the give tool, by content file.
 * @var array{nightDone: bool, nightStep: int, briefingsHad: int, briefings: int, setsFound: int, sets: int, eventsFound: int, events: int, openSet: int|null, due: int|null, share: int, waiting: bool, next: bool} $story
 *     Where the player's story stands.
 * @var array{current: string, bosses: list<array{id: string, name: string, beaten: bool}>, freed: bool, town: string, steps: list<array{value: string, label: string}>, open: bool} $runs
 *     Where the player's boss runs stand, and every step of every run for the start tool.
 * @var array{jobs: list<array{id: string, progress: int, count: int, pay: int, done: bool}>, devBoard: bool, fullBoards: int, every: int, held: int, most: int, usedToday: bool} $board
 *     Where the player's safehouse board and second winds stand.
 * @var list<array{id: string, label: string}> $jobs Every job, for the board tools.
 * @var array{name: string, jobs: list<array{line: string, done: string, pay: int}>, pay: int, wind: string|null}|null $boardNews
 *     What the last board tool did, if it finished a job or gave a second wind.
 * @var array{kind: string, text: string}|null $flash
 */

use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\View\Hud;

$patrolNow = match (true) {
    $patrol === null => 'None yet',
    $patrol->status === PatrolStatus::Fight && $patrol->fight !== null => sprintf('Fight open: %s, round %d', $patrol->fight->enemyId, $patrol->fight->round + 1),
    $patrol->status === PatrolStatus::Event => sprintf('Choice waiting: %s', $patrol->eventId ?? ''),
    default => sprintf('Last one: %s', $patrol->status->value),
};

$inventory = $state->inventory;
$wornNow = [];
foreach (Slot::cases() as $slot) {
    $worn = $inventory->worn($slot);
    $wornNow[$slot->label()] = $worn === null ? 'None' : sprintf('%s, level %d', $worn->item->id, $worn->item->level);
}

$healingNow = match (true) {
    $state->outUntilReset, $fightOpen => 'Paused',
    $state->health >= $state->maxHealth => 'Full',
    default => 'On',
};

$numberTools = [
    [
        'tool' => 'health',
        'title' => 'Set your health',
        'label' => 'Health',
        'help' => sprintf('0 to %d. Now %d.', $state->maxHealth, $state->health),
        'button' => 'Set health',
    ],
    [
        'tool' => 'supplies',
        'title' => 'Give yourself supplies',
        'label' => 'Supplies to add',
        'help' => sprintf('Added to what you carry. Now %d.', $state->supplies),
        'button' => 'Add supplies',
    ],
    [
        'tool' => 'stashed',
        'title' => 'Set your stash',
        'label' => 'Stashed supplies',
        'help' => sprintf('0 or more. Now %d. A loss leaves the stash alone.', $state->stashed),
        'button' => 'Set stash',
    ],
    [
        'tool' => 'time',
        'title' => 'Let time pass',
        'label' => 'Minutes',
        'help' => sprintf(
            '1 to %d. Moves your healing clock back, so natural healing shows without the wait: empty to full takes %d minutes. No health comes back while health is full, a fight is open or you are out until %s.',
            $minutesToFull,
            $minutesToFull,
            $resetTime,
        ),
        'button' => 'Let time pass',
    ],
    [
        'tool' => 'patrols',
        'title' => 'Set patrols left',
        'label' => 'Patrols left',
        'help' => sprintf('0 to %d. Now %d.', $state->patrolsPerDay, $state->patrolsLeft),
        'button' => 'Set patrols',
    ],
    [
        'tool' => 'level',
        'title' => 'Set your level',
        'label' => 'Level',
        'help' => sprintf('1 to %d. Now %d. XP goes to the level\'s mark and the level\'s growth comes with it: full health, Attack and Defense. Health moves by as much as full health does. No banner.', $maxLevel, $state->level),
        'button' => 'Set level',
    ],
    [
        'tool' => 'xp',
        'title' => 'Set your XP',
        'label' => 'XP',
        'help' => $state->isTopLevel()
            ? sprintf('0 or more. Now %d, at the top level. The level follows the XP, with its growth. No banner. To see the banner, set XP just under a mark and win a fight.', $state->xp)
            : sprintf('0 or more. Now %d. Level %d starts at %d XP. The level follows the XP, with its growth. No banner. To see the banner, set XP just under a mark and win a fight.', $state->xp, $state->level + 1, $state->stats->nextMark ?? 0),
        'button' => 'Set XP',
    ],
];
?>
<section class="form-page">
<?= $view->render('partials/form-head', ['kicker' => 'Development only', 'heading' => 'Dev tools', 'flash' => $flash]) ?>
<?php if ($boardNews !== null): ?>
<?= $view->render('partials/board-news', $boardNews) ?>
<?php endif ?>
  <div class="story">
    <p>For testing the game day on the dev site. Only admins see this page, it doesn't exist in production, and every use is logged.</p>
  </div>

  <div class="dev-tools">
    <section class="panel" aria-labelledby="dev-state-title">
      <div class="panel__head"><h2 class="label" id="dev-state-title">Your game day</h2></div>
      <div class="panel__body">
        <dl class="stats stats--two">
          <div class="stat stat--wide"><dt class="label">Game day</dt><dd class="readout"><?= e($state->gameDay) ?></dd></div>
          <div class="stat"><dt class="label">Health</dt><dd class="readout text-player"><?= e($state->health) ?>/<?= e($state->maxHealth) ?></dd></div>
          <div class="stat"><dt class="label">Patrols left</dt><dd class="readout"><?= e($state->patrolsLeft) ?>/<?= e($state->patrolsPerDay) ?></dd></div>
          <div class="stat"><dt class="label">Supplies carried</dt><dd class="readout text-loot"><?= e(Hud::pad($state->supplies)) ?></dd></div>
          <div class="stat"><dt class="label">Supplies stashed</dt><dd class="readout text-loot"><?= e(Hud::pad($state->stashed)) ?></dd></div>
          <div class="stat"><dt class="label">Level</dt><dd class="readout"><?= e(Hud::pad($state->level, 2)) ?></dd></div>
          <div class="stat"><dt class="label">XP</dt><dd class="readout"><?= e($state->xp) ?></dd></div>
          <div class="stat"><dt class="label">Attack</dt><dd class="readout"><?= e($state->stats->attack) ?></dd></div>
          <div class="stat"><dt class="label">Defense</dt><dd class="readout"><?= e($state->stats->defense) ?></dd></div>
<?php foreach ($wornNow as $slotLabel => $wornLabel): ?>
          <div class="stat stat--wide"><dt class="label"><?= e($slotLabel) ?></dt><dd class="readout"><?= e($wornLabel) ?></dd></div>
<?php endforeach ?>
          <div class="stat"><dt class="label">Pack</dt><dd class="readout"><?= e($inventory->packCount()) ?>/<?= e($inventory->packSize) ?></dd></div>
          <div class="stat"><dt class="label">Next win drops</dt><dd class="readout"><?= e($state->dropNextWin ? 'Yes' : 'By chance') ?></dd></div>
          <div class="stat"><dt class="label">Out until <?= e($resetTime) ?></dt><dd class="readout"><?= e($state->outUntilReset ? 'Yes' : 'No') ?></dd></div>
          <div class="stat"><dt class="label">Natural healing</dt><dd class="readout"><?= e($healingNow) ?></dd></div>
          <div class="stat stat--wide"><dt class="label">Patrol</dt><dd class="readout"><?= e($patrolNow) ?></dd></div>
        </dl>
<?php if ($daysAhead > 0): ?>
        <p>Your game day runs <?= e($daysAhead) ?> <?= e($daysAhead === 1 ? 'day' : 'days') ?> ahead of the clock, which is on <?= e($clockDay) ?>. Your day still rolls over at every <?= e($resetTime) ?>.</p>
<?php else: ?>
        <p>Your game day is the clock's day.</p>
<?php endif ?>
      </div>
    </section>

    <section class="panel" aria-labelledby="dev-story-title">
      <div class="panel__head"><h2 class="label" id="dev-story-title">Your story</h2></div>
      <div class="panel__body">
        <dl class="stats stats--two">
          <div class="stat stat--wide"><dt class="label">Invasion night</dt><dd class="readout"><?= e($story['nightDone'] ? 'Done' : sprintf('Not done, at step %d', $story['nightStep'] + 1)) ?></dd></div>
          <div class="stat"><dt class="label">Briefings had</dt><dd class="readout"><?= e($story['briefingsHad']) ?>/<?= e($story['briefings']) ?></dd></div>
          <div class="stat"><dt class="label">Sets found</dt><dd class="readout"><?= e($story['setsFound']) ?>/<?= e($story['sets']) ?></dd></div>
          <div class="stat"><dt class="label">Story events found</dt><dd class="readout"><?= e($story['eventsFound']) ?>/<?= e($story['events']) ?></dd></div>
          <div class="stat"><dt class="label">Open set</dt><dd class="readout"><?= e($story['openSet'] === null ? 'None' : sprintf('Set %d', $story['openSet'])) ?></dd></div>
          <div class="stat"><dt class="label">Story share</dt><dd class="readout"><?= e($story['waiting'] && $story['share'] > 0 ? 'Every patrol: a step waits' : sprintf('%d%%', $story['share'])) ?></dd></div>
          <div class="stat"><dt class="label">Briefing due</dt><dd class="readout"><?= e($story['due'] === null ? 'None' : sprintf('Briefing %d', $story['due'])) ?></dd></div>
          <div class="stat stat--wide"><dt class="label">Next patrol</dt><dd class="readout"><?= e(($story['next'] || $story['waiting']) && $story['share'] > 0 ? 'Story event' : 'As usual') ?></dd></div>
        </dl>
        <p>The story share is the chance a patrol's event is a story event from the open set. While a briefing, or City Hall, waits for its set, every patrol is a story event until the set is found.</p>
      </div>
    </section>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-jump-title">
      <div class="panel__head"><h2 class="label" id="dev-jump-title">Jump to the next <?= e($resetTime) ?></h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="jump">
        <p>Rolls your game day over now: a new standing order and loudspeaker line, patrols refilled, health full, the lock lifted. Your game day moves one day ahead of the clock. An open fight stays open and keeps your health, as it does at the real <?= e($resetTime) ?>.</p>
        <button class="btn btn--primary" type="submit">Jump to <?= e($resetTime) ?></button>
      </div>
    </form>

<?php foreach ($numberTools as $tool): ?>
    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-<?= e($tool['tool']) ?>-title">
      <div class="panel__head"><h2 class="label" id="dev-<?= e($tool['tool']) ?>-title"><?= e($tool['title']) ?></h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="<?= e($tool['tool']) ?>">
<?= $view->render('partials/field', [
    'id' => 'dev-' . $tool['tool'],
    'name' => 'value',
    'label' => $tool['label'],
    'type' => 'text',
    'value' => '',
    'autocomplete' => 'off',
    'help' => $tool['help'],
    'attrs' => ['inputmode' => 'numeric'],
]) ?>
        <button class="btn" type="submit"><?= e($tool['button']) ?></button>
      </div>
    </form>
<?php endforeach ?>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-lock-title">
      <div class="panel__head"><h2 class="label" id="dev-lock-title">Out until <?= e($resetTime) ?></h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
<?php if ($state->outUntilReset): ?>
        <input type="hidden" name="tool" value="unlock">
        <p>You're locked out until <?= e($resetTime) ?>.</p>
        <button class="btn" type="submit">Clear the lock</button>
<?php else: ?>
        <input type="hidden" name="tool" value="lock">
        <p>No lock now. A lost fight sets it. Set it here to see the town and the patrol screen while locked.</p>
        <button class="btn" type="submit">Lock until <?= e($resetTime) ?></button>
<?php endif ?>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-give-title">
      <div class="panel__head"><h2 class="label" id="dev-give-title">Give yourself an item</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="give">
        <div class="field">
          <label class="label" for="dev-give">Item</label>
          <select class="input" id="dev-give" name="value" aria-describedby="dev-give-help">
<?php foreach ($items as $file => $choices): ?>
            <optgroup label="<?= e($file) ?>">
<?php foreach ($choices as $choice): ?>
              <option value="<?= e($choice['id']) ?>"><?= e($choice['label']) ?></option>
<?php endforeach ?>
            </optgroup>
<?php endforeach ?>
          </select>
          <p class="field__help" id="dev-give-help">Goes in your pack, at any level, while it has room: <?= e($inventory->packCount()) ?> of <?= e($inventory->packSize) ?> now. Wear it from the Gear tab.</p>
        </div>
        <button class="btn" type="submit">Give item</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-drop-title">
      <div class="panel__head"><h2 class="label" id="dev-drop-title">Make your next win drop gear</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
<?php if ($state->dropNextWin): ?>
        <input type="hidden" name="tool" value="drop-off">
        <p>On: your next win drops gear, from the beaten enemy's side, at your level's tier. Then it's off again.</p>
        <button class="btn" type="submit">Back to chance</button>
<?php else: ?>
        <input type="hidden" name="tool" value="drop-on">
        <p>Off: wins drop gear only by chance. Turn it on to see a drop on your next win's result.</p>
        <button class="btn" type="submit">Drop on my next win</button>
<?php endif ?>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-empty-title">
      <div class="panel__head"><h2 class="label" id="dev-empty-title">Empty your pack</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="empty-pack">
        <p>Leaves everything in your pack behind: <?= e($inventory->packCount()) ?> of <?= e($inventory->packSize) ?> now. What you wear stays.</p>
        <button class="btn" type="submit">Empty pack</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-story-step-title">
      <div class="panel__head"><h2 class="label" id="dev-story-step-title">Set the story step</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="story-step">
        <p>Marks invasion night done and sets the briefings you have had and the sets you have found, from the first. No supply drop is paid. Sets open in order: set 1 after invasion night, each next set after the briefing before it, and the last set after Bakalar.</p>
<?= $view->render('partials/field', [
    'id' => 'dev-story-briefings',
    'name' => 'briefings',
    'label' => 'Briefings had',
    'type' => 'text',
    'value' => (string) $story['briefingsHad'],
    'autocomplete' => 'off',
    'help' => sprintf('0 to %d. Now %d.', $story['briefings'], $story['briefingsHad']),
    'attrs' => ['inputmode' => 'numeric'],
]) ?>
<?= $view->render('partials/field', [
    'id' => 'dev-story-sets',
    'name' => 'sets',
    'label' => 'Sets found',
    'type' => 'text',
    'value' => (string) $story['setsFound'],
    'autocomplete' => 'off',
    'help' => sprintf('0 to %d. Now %d.', $story['sets'], $story['setsFound']),
    'attrs' => ['inputmode' => 'numeric'],
]) ?>
        <button class="btn" type="submit">Set the story step</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-story-next-title">
      <div class="panel__head"><h2 class="label" id="dev-story-next-title">Make the next patrol a story event</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
<?php if ($story['next']): ?>
        <input type="hidden" name="tool" value="story-next-off">
        <p>On: your next patrol runs into a story event from the open set. Then it's off again.</p>
        <button class="btn" type="submit">Back to the share</button>
<?php else: ?>
        <input type="hidden" name="tool" value="story-next-on">
        <p>Off: story events turn up at the story share, or on every patrol while a step waits for its set. Turn it on to meet one on your next patrol.</p>
        <button class="btn" type="submit">Story event next patrol</button>
<?php endif ?>
      </div>
    </form>

    <section class="panel" aria-labelledby="dev-runs-title">
      <div class="panel__head"><h2 class="label" id="dev-runs-title">Your boss runs</h2></div>
      <div class="panel__body">
        <dl class="stats stats--two">
          <div class="stat stat--wide"><dt class="label">Run</dt><dd class="readout"><?= e($runs['current']) ?></dd></div>
<?php foreach ($runs['bosses'] as $boss): ?>
          <div class="stat"><dt class="label"><?= e($boss['name']) ?></dt><dd class="readout"><?= e($boss['beaten'] ? 'Beaten' : 'Not beaten') ?></dd></div>
<?php endforeach ?>
          <div class="stat stat--wide"><dt class="label">Columbus</dt><dd class="readout"><?= e($runs['freed'] ? 'Free' : 'Occupied') ?></dd></div>
          <div class="stat stat--wide"><dt class="label">Town button</dt><dd class="readout"><?= e($runs['town']) ?></dd></div>
        </dl>
<?php if ($runs['open']): ?>
        <p><a class="btn" href="/run">Go to the run</a></p>
<?php endif ?>
      </div>
    </section>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-run-start-title">
      <div class="panel__head"><h2 class="label" id="dev-run-start-title">Start a run at any step</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="run-start">
        <div class="field">
          <label class="label" for="dev-run-start">Run and step</label>
          <select class="input" id="dev-run-start" name="value" aria-describedby="dev-run-start-help">
<?php foreach ($runs['steps'] as $step): ?>
            <option value="<?= e($step['value']) ?>"><?= e($step['label']) ?></option>
<?php endforeach ?>
          </select>
          <p class="field__help" id="dev-run-start-help">Starts the run on that card or fight, from your health as it is. It uses no patrol and skips what the run waits on, but not a beaten boss, an open fight or event, or no health. An open run is dropped.</p>
        </div>
        <button class="btn" type="submit">Start the run</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-run-signature-title">
      <div class="panel__head"><h2 class="label" id="dev-run-signature-title">Make the boss's next turn its signature move</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="run-signature">
        <p>In the boss fight that is open, or in the run's boss fight when it starts. A boss calls its extra guard once a fight.</p>
        <button class="btn" type="submit">Signature move next</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-boss-title">
      <div class="panel__head"><h2 class="label" id="dev-boss-title">Set a boss beaten or not</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <div class="field">
          <label class="label" for="dev-boss">Boss</label>
          <select class="input" id="dev-boss" name="value" aria-describedby="dev-boss-help">
<?php foreach ($runs['bosses'] as $boss): ?>
            <option value="<?= e($boss['id']) ?>"><?= e($boss['name']) ?></option>
<?php endforeach ?>
          </select>
          <p class="field__help" id="dev-boss-help">What a win sets, with nothing paid: Bakalar opens the last set, City Hall frees Columbus. City Hall beaten needs Bakalar beaten, so setting it sets both, and clearing Bakalar clears both. An open run is dropped.</p>
        </div>
        <button class="btn" type="submit" name="tool" value="boss-on">Set beaten</button>
        <button class="btn" type="submit" name="tool" value="boss-off">Set not beaten</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-free-title">
      <div class="panel__head"><h2 class="label" id="dev-free-title"><?= e($runs['freed'] ? 'Take Columbus back' : 'Free Columbus') ?></h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
<?php if ($runs['freed']): ?>
        <input type="hidden" name="tool" value="free-off">
        <p>City Hall is not beaten again: the town is occupied, patrols meet the enemy at full strength, and the City Hall run is open. Bakalar stays beaten.</p>
        <button class="btn" type="submit">Take Columbus back</button>
<?php else: ?>
        <input type="hidden" name="tool" value="free-on">
        <p>The whole story to its end: invasion night done, every briefing had, every set found and both bosses beaten, with nothing paid. The town is freed and patrols meet holdouts.</p>
        <button class="btn" type="submit">Free Columbus</button>
<?php endif ?>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-boss-reset-title">
      <div class="panel__head"><h2 class="label" id="dev-boss-reset-title">Reset the bosses</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="boss-reset">
        <p>Neither boss beaten, and no run, open or played. Your briefings and story events stay. Gear and supplies from wins stay.</p>
        <button class="btn" type="submit">Reset the bosses</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-night-title">
      <div class="panel__head"><h2 class="label" id="dev-night-title">Replay invasion night</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="night-replay">
        <p>Starts invasion night again from its first card. Your briefings and story events stay. Until you report in, the town and the patrol screen send you back to it. This page stays open.</p>
        <button class="btn" type="submit">Replay invasion night</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-story-reset-title">
      <div class="panel__head"><h2 class="label" id="dev-story-reset-title">Reset the story</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="story-reset">
        <p>Back to before invasion night: no briefings had, no story events found, no boss beaten and no run. Supplies from drops and gear from wins stay.</p>
        <button class="btn" type="submit">Reset the story</button>
      </div>
    </form>

    <section class="panel" aria-labelledby="dev-board-title">
      <div class="panel__head"><h2 class="label" id="dev-board-title">Your board</h2></div>
      <div class="panel__body">
        <dl class="stats stats--two">
<?php foreach ($board['jobs'] as $job): ?>
          <div class="stat stat--wide"><dt class="label"><?= e($job['id']) ?></dt><dd class="readout"><?= e(sprintf('%d of %d, pays %d%s', $job['progress'], $job['count'], $job['pay'], $job['done'] ? ', done' : '')) ?></dd></div>
<?php endforeach ?>
          <div class="stat"><dt class="label">Full-board days</dt><dd class="readout"><?= e($board['fullBoards']) ?></dd></div>
          <div class="stat"><dt class="label">Second winds</dt><dd class="readout"><?= e($board['held']) ?>/<?= e($board['most']) ?></dd></div>
          <div class="stat"><dt class="label">Used today</dt><dd class="readout"><?= e($board['usedToday'] ? 'Yes' : 'No') ?></dd></div>
          <div class="stat"><dt class="label">Board</dt><dd class="readout"><?= e($board['devBoard'] ? 'Set by hand' : 'The day\'s own') ?></dd></div>
        </dl>
        <p><?= e(sprintf('Every %d full-board days give a second wind. A player holds %d at most.', $board['every'], $board['most'])) ?></p>
      </div>
    </section>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-board-set-title">
      <div class="panel__head"><h2 class="label" id="dev-board-set-title">Set today's board</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="board-set">
        <p>Puts the jobs you pick on your board for today, all different. Progress on them starts at 0. At <?= e($resetTime) ?> the day's own board comes back.</p>
<?php foreach ($board['jobs'] as $place => $current): ?>
        <div class="field">
          <label class="label" for="dev-board-job<?= e($place + 1) ?>"><?= e(sprintf('Job %d', $place + 1)) ?></label>
          <select class="input" id="dev-board-job<?= e($place + 1) ?>" name="job<?= e($place + 1) ?>">
<?php foreach ($jobs as $choice): ?>
            <option value="<?= e($choice['id']) ?>"<?php if ($choice['id'] === $current['id']): ?> selected<?php endif ?>><?= e($choice['label']) ?></option>
<?php endforeach ?>
          </select>
        </div>
<?php endforeach ?>
        <button class="btn" type="submit">Set the board</button>
      </div>
    </form>
<?php if ($board['devBoard']): ?>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-board-clear-title">
      <div class="panel__head"><h2 class="label" id="dev-board-clear-title">Back to the day's board</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="board-clear">
        <p>Puts the day's own board back, the one everyone sees. Progress on it starts at 0.</p>
        <button class="btn" type="submit">Back to the day's board</button>
      </div>
    </form>
<?php endif ?>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-job-finish-title">
      <div class="panel__head"><h2 class="label" id="dev-job-finish-title">Finish a job</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="job-finish">
<?php if ($board['jobs'] !== [] && count(array_filter($board['jobs'], static fn (array $job): bool => !$job['done'])) === 0): ?>
        <p>Every job on today's board is done.</p>
<?php else: ?>
        <div class="field">
          <label class="label" for="dev-job-finish">Job</label>
          <select class="input" id="dev-job-finish" name="value" aria-describedby="dev-job-finish-help">
<?php foreach ($board['jobs'] as $job): ?>
<?php if (!$job['done']): ?>
            <option value="<?= e($job['id']) ?>"><?= e(sprintf('%s, %d of %d', $job['id'], $job['progress'], $job['count'])) ?></option>
<?php endif ?>
<?php endforeach ?>
          </select>
          <p class="field__help" id="dev-job-finish-help">Counts it to the end, as play would: it pays into what you carry, and the day's last job makes a full board, which can give a second wind.</p>
        </div>
        <button class="btn" type="submit">Finish the job</button>
<?php endif ?>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-full-boards-title">
      <div class="panel__head"><h2 class="label" id="dev-full-boards-title">Set the full-board days</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="full-boards">
<?= $view->render('partials/field', [
    'id' => 'dev-full-boards',
    'name' => 'value',
    'label' => 'Full-board days',
    'type' => 'text',
    'value' => (string) $board['fullBoards'],
    'autocomplete' => 'off',
    'help' => sprintf('0 or more. Now %d. Set %d, then finish today\'s board, to earn a second wind.', $board['fullBoards'], $board['every'] - 1),
    'attrs' => ['inputmode' => 'numeric'],
]) ?>
        <button class="btn" type="submit">Set full-board days</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-wind-board-title">
      <div class="panel__head"><h2 class="label" id="dev-wind-board-title">Give a second wind, as from the board</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="wind-board">
        <p><?= e(sprintf('Gives one with the board\'s line, without counting a full board. Holding %d, nothing comes and the "holding two" line shows.', $board['most'])) ?></p>
        <button class="btn" type="submit">Give one from the board</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-wind-boss-title">
      <div class="panel__head"><h2 class="label" id="dev-wind-boss-title">Give a second wind, as from a boss</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="wind-boss">
        <p>Fires the hook every boss win calls: one second wind with the boss's line, with nothing else paid.</p>
        <button class="btn" type="submit">Give one from a boss</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-wind-clear-title">
      <div class="panel__head"><h2 class="label" id="dev-wind-clear-title">Clear "used today"</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="wind-clear">
        <p><?= e($board['usedToday'] ? 'You used a second wind today. Clear it to use another after your next loss.' : 'You haven\'t used a second wind today. Nothing to clear.') ?></p>
        <button class="btn" type="submit">Clear used today</button>
      </div>
    </form>

<?php if ($daysAhead > 0): ?>
    <form class="panel" method="post" action="/dev/tools" aria-labelledby="dev-clock-title">
      <div class="panel__head"><h2 class="label" id="dev-clock-title">Back to the clock's day</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="clock">
        <p>Undoes every jump: your game day goes back to <?= e($clockDay) ?>, with the same lines everyone else sees. Nothing else changes.</p>
        <button class="btn" type="submit">Back to <?= e($clockDay) ?></button>
      </div>
    </form>
<?php endif ?>
  </div>

  <ul class="link-list">
    <li><a href="/dev/net">The radio net's dev tools</a></li>
    <li><a href="/town">Back to town</a></li>
  </ul>
</section>
