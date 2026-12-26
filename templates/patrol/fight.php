<?php

declare(strict_types=1);

/**
 * A fight: the enemy on the picture, both health bars, what just happened and the moves right after
 * it, then the enemy's role and card line, and the whole log once it holds more than the last round. A
 * patrol's fight, a boss run's and invasion night's guided fight all show here.
 *
 * A fight opens at its top. After a move the page lands on #last-round, the empty spot at the start of
 * the last round. app.css puts it at the round's bottom edge, right over the moves, so they end up in
 * the same place however long the round's words are.
 *
 * @var \FreeCountry\View\View $view
 * @var string $where Where the fight is, on the picture beside "Contact": the patrol's risk, the run's
 *     fight, like "Bakalar, fight 1 of 3", or "Invasion night".
 * @var \FreeCountry\Game\Combat\Fight $fight
 * @var string $enemyName
 * @var string $role The enemy's role, or "Boss".
 * @var string $card The enemy's card line. Empty for a boss: the role goes on the picture instead.
 * @var list<string> $paragraphs Above the fight: an event choice's lines, when an event turned into
 *     this fight, or the line of the guided fight's step.
 * @var int $health The player's health.
 * @var int $maxHealth The player's full health.
 * @var list<array{time: string, round: int, text: string, values: list<array{text: string, kind: string}>}> $lastRound
 * @var list<array{time: string, round: int, text: string, values: list<array{text: string, kind: string}>}> $log
 * @var string $controlsHtml The rendered moves, or the button that goes on once the fight is over.
 * @var array{kind: string, text: string}|null $flash
 * @var string $feedTime
 * @var string $feedZone
 */

$round = $fight->isOpen() ? $fight->round + 1 : $fight->round;
$spoken = sprintf('%s, round %d', $where, $round);
?>
<div class="scr scr--fight">
  <?= $view->render('partials/view', ['title' => $enemyName, 'art' => 'enemy-' . $fight->enemyId, 'alt' => $enemyName, 'left' => ['Contact', $where], 'feed' => 'Feed 02', 'right' => ['Round ' . sprintf('%02d', $round), $feedTime . ' ' . $feedZone], 'mark' => $card === '' ? $role : '', 'live' => true, 'tall' => true, 'spoken' => $card === '' ? $spoken . '. ' . $role : $spoken]) ?>
  <div class="scr__day scr__day--fight">
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
<?php if ($paragraphs !== []): ?>
    <div class="tells"><?php foreach ($paragraphs as $paragraph): ?><p><?= e($paragraph) ?></p><?php endforeach ?></div>
<?php endif ?>
    <div class="duel">
      <?= $view->render('partials/meter', ['label' => $enemyName . ' health', 'value' => $fight->enemyHealth, 'max' => $fight->enemy->health, 'kind' => 'threat']) ?>
      <?= $view->render('partials/meter', ['label' => 'Your health', 'value' => $health, 'max' => $maxHealth, 'kind' => 'player']) ?>
    </div>
    <section class="last" aria-labelledby="last-title">
      <span class="last__land" id="last-round"></span>
      <h2 class="label" id="last-title"><?= e($fight->round === 0 ? 'Contact' : 'Last round') ?></h2>
      <?= $view->render('partials/log', ['label' => $fight->round === 0 ? 'Contact' : 'Round ' . $fight->round, 'rows' => $lastRound]) ?>
    </section>
    <?= $controlsHtml ?>
  </div>
  <div class="scr__voices">
<?php if ($card !== ''): ?>
    <p class="who"><span class="badge badge--threat"><?= e($role) ?></span> <?= e($card) ?></p>
<?php endif ?>
<?php if (count($log) > count($lastRound)): ?>
    <section class="last" aria-labelledby="fight-log-title">
      <h2 class="label" id="fight-log-title">Combat log</h2>
      <?= $view->render('partials/log', ['label' => 'Combat log', 'rows' => $log]) ?>
    </section>
<?php endif ?>
  </div>
</div>
