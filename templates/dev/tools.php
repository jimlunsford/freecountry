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
    <li><a href="/town">Back to town</a></li>
  </ul>
</section>
