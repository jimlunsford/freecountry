<?php

declare(strict_types=1);

/**
 * A voice on the town screen: a heading, who speaks, their portrait and today's line.
 *
 * @var \FreeCountry\View\View $view
 * @var string $id The heading's id.
 * @var int $headingLevel 2 on the town. The style guide uses 3.
 * @var string $title What the panel holds, like "Standing orders".
 * @var string $speaker Who speaks, from the content.
 * @var string $line Today's line, from the content.
 * @var string $art The portrait's art name.
 */

$headingTag = 'h' . max(2, min(6, $headingLevel));
?>
<section class="panel voice" aria-labelledby="<?= e($id) ?>">
  <div class="panel__head">
    <<?= e($headingTag) ?> class="label" id="<?= e($id) ?>"><?= e($title) ?></<?= e($headingTag) ?>>
  </div>
  <div class="panel__body dialogue__body">
    <?= $view->art($art, '', 'dialogue__portrait') ?>
    <div>
      <p class="label voice__speaker"><?= e($speaker) ?></p>
      <p><?= e($line) ?></p>
    </div>
  </div>
</section>
