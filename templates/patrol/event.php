<?php

declare(strict_types=1);

/**
 * An event on patrol: its title, its scene and its choices.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var \FreeCountry\Game\Patrol\Patrol $patrol
 * @var array{id: string, title: string, text: list<string>, choices: list<array{id: string, label: string, text: list<string>, sometimes: list<string>}>} $event
 * @var string $artAlt
 * @var array{kind: string, text: string}|null $flash
 * @var string $feedTime
 * @var string $feedZone
 */

?>
<div class="scr">
  <?= $view->render('partials/view', ['title' => $event['title'], 'art' => 'scene-event', 'alt' => $artAlt, 'left' => ['Live', $patrol->risk->title()], 'feed' => 'Feed 02', 'right' => ['Columbus IN', $feedTime . ' ' . $feedZone], 'live' => true, 'tall' => true, 'spoken' => $patrol->risk->title()]) ?>
  <div class="scr__day">
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
    <div class="tells">
<?php foreach ($event['text'] as $paragraph): ?>
      <p><?= e($paragraph) ?></p>
<?php endforeach ?>
    </div>
    <div class="choose">
<?php foreach ($event['choices'] as $number => $choice): ?>
      <?= $view->render('partials/button', ['b' => ['label' => $choice['label'], 'post' => '/patrol/choice', 'fields' => ['patrol' => (string) $patrol->serial, 'choice' => $choice['id']]], 'class' => 'choose__one', 'index' => sprintf('%02d', $number + 1)]) ?>
<?php endforeach ?>
    </div>
  </div>
</div>
