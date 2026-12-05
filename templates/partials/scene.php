<?php

declare(strict_types=1);

/**
 * The scene card, the base of every game screen. Render it with $view->scene([...]).
 *
 *   1. Art at the top, framed as a drone feed.
 *   2. Story text in the middle.
 *   3. Two to four big actions at the bottom, where the thumb lands. A screen with more to
 *      offer, like a fight's moves, passes its own controls instead.
 *
 * @var \FreeCountry\View\View $view
 * @var string $heading The screen's heading.
 * @var int $headingLevel 1 on a game screen. The style guide uses 3.
 * @var string $kicker A short label above the heading. May be empty.
 * @var string $art Art name for the feed.
 * @var string $artAlt What the art shows.
 * @var list<string> $hud Feed HUD chips. May be empty.
 * @var bool $live Show the red "recording" square on the feed.
 * @var bool $portrait The art is a square portrait: the feed shows it whole, not cropped.
 * @var string $title A heading above the story text. May be empty.
 * @var list<string> $paragraphs Story text, one entry per paragraph.
 * @var string $bodyHtml Extra rendered markup after the story text. May be empty.
 * @var list<array{label: string, href?: string, post?: string, name?: string, value?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}> $actions
 * @var string $controlsHtml Rendered controls in place of the actions. May be empty.
 */

$level = max(1, min(5, $headingLevel));
$headingTag = 'h' . $level;
$titleTag = 'h' . ($level + 1);
?>
<section class="scene">
  <header class="scene__head">
<?php if ($kicker !== ''): ?>
    <p class="label"><?= e($kicker) ?></p>
<?php endif ?>
    <<?= e($headingTag) ?> class="scene__title"><?= e($heading) ?></<?= e($headingTag) ?>>
  </header>
  <?= $view->render('partials/feed', ['art' => $art, 'alt' => $artAlt, 'hud' => $hud, 'live' => $live, 'portrait' => $portrait]) ?>
  <div class="scene__body story">
<?php if ($title !== ''): ?>
    <<?= e($titleTag) ?> class="scene__subtitle"><?= e($title) ?></<?= e($titleTag) ?>>
<?php endif ?>
<?php foreach ($paragraphs as $paragraph): ?>
    <p><?= e($paragraph) ?></p>
<?php endforeach ?>
    <?= $bodyHtml ?>
  </div>
<?php if ($controlsHtml !== ''): ?>
  <?= $controlsHtml ?>
<?php else: ?>
  <?= $view->render('partials/actions', ['actions' => $actions]) ?>
<?php endif ?>
</section>
