<?php

declare(strict_types=1);

/**
 * One scene card of the story, one a screen: invasion night's, or a briefing's. The card's
 * paragraphs, with the player's background line when the card has one, and its buttons.
 *
 * @var \FreeCountry\View\View $view
 * @var string $progress How far along the player is, on the picture, like "2 of 7".
 * @var string $heading
 * @var string $art
 * @var string $artAlt
 * @var list<string> $paragraphs
 * @var string|null $label The card's label, when it has one: a closing card's.
 * @var string $extraHtml Rendered panels after the card, like a briefing's order. May be empty.
 * @var list<array{label: string, href?: string, post?: string, name?: string, value?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}> $actions
 * @var array{kind: string, text: string}|null $flash
 * @var string $feedTime
 * @var string $feedZone
 */

?>
<div class="scr scr--card">
  <?= $view->render('partials/view', ['title' => $heading, 'art' => $art, 'alt' => $artAlt, 'left' => ['Live', $progress], 'feed' => 'Feed 00', 'right' => ['Columbus IN', $feedTime . ' ' . $feedZone], 'live' => false, 'tall' => true, 'spoken' => $progress]) ?>
  <div class="scr__day">
    <div class="tells">
<?php foreach ($paragraphs as $paragraph): ?>
      <p><?= e($paragraph) ?></p>
<?php endforeach ?>
<?php if ($label !== null): ?>
      <p class="label"><?= e($label) ?></p>
<?php endif ?>
    </div>
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
    <?= $extraHtml ?>
    <div class="card__go">
<?php foreach ($actions as $number => $action): ?>
      <?= $view->render('partials/button', ['b' => $action, 'class' => $number === 0 ? 'scr__lead' : 'card__other', 'index' => sprintf('%02d', $number + 1)]) ?>
<?php endforeach ?>
    </div>
  </div>
</div>
