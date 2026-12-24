<?php

declare(strict_types=1);

/**
 * A voice in a panel: what the panel holds, who speaks, their portrait and what they say. Harlan's
 * orders and the loudspeaker in the town, Reyes at the aid station, Dutch in his garage, and a new
 * order at the end of a briefing or a win.
 *
 * @var \FreeCountry\View\View $view
 * @var string $id The heading's id.
 * @var int $headingLevel 2 on a screen. The style guide uses 3.
 * @var string $title What the panel holds, like "Standing orders".
 * @var string $speaker Who speaks, from the content.
 * @var string $line What they say, from the content. Empty when only an order or buttons show.
 * @var string $art The portrait's art name.
 * @var string|null $order The current order, over the line, with a badge in front that says so.
 * @var list<array{label: string, href?: string, post?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}>|null $buttons
 *     Buttons under the words, like the one that opens a briefing.
 */

$headingTag = 'h' . max(2, min(6, $headingLevel));
$order ??= '';
$buttons ??= [];
?>
<section class="panel says" aria-labelledby="<?= e($id) ?>">
  <div class="panel__head">
    <<?= e($headingTag) ?> class="label" id="<?= e($id) ?>"><?= e($title) ?></<?= e($headingTag) ?>>
    <p class="label says__who"><?= e($speaker) ?></p>
  </div>
  <div class="panel__body says__body">
    <?= $view->art($art, '', 'dialogue__portrait') ?>
    <div class="says__words">
<?php if ($order !== ''): ?>
      <p><span class="badge">Current order</span> <?= e($order) ?></p>
<?php endif ?>
<?php if ($line !== ''): ?>
      <p><?= e($line) ?></p>
<?php endif ?>
<?php if ($buttons !== []): ?>
      <div class="says__buttons">
<?php foreach ($buttons as $button): ?>
        <?= $view->render('partials/button', ['b' => $button, 'class' => 'btn--compact', 'index' => '']) ?>
<?php endforeach ?>
      </div>
<?php endif ?>
    </div>
  </div>
</section>
