<?php

declare(strict_types=1);

/**
 * The picture at the top of a screen, framed as a drone feed, with the screen's name on it and tags
 * in its corners. The tags are decoration, so screen readers skip them: what only a tag says goes in
 * $spoken too.
 *
 * @var \FreeCountry\View\View $view
 * @var string $title The screen's name. A longer one steps down in size.
 * @var string $art
 * @var string $alt
 * @var list<string> $left Tags at the top left. The first gets the red square when $live.
 * @var string $feed The tag at the top right.
 * @var list<string> $right Tags at the bottom right.
 * @var string|null $mark A tag in the threat color, before the ones at the bottom right: "Boss".
 * @var bool $live
 * @var bool $tall A taller picture on a desktop, on the screens with little to read under it.
 * @var bool|null $portrait The art is a square portrait: it shows whole, not cropped.
 * @var bool|null $plain The town's picture: no shade under the name, one tag at the top left, and the tags at
 *     the bottom right in one row, because "Town" is short and never meets them.
 * @var string $spoken Words for screen readers that only the tags show, like the risk and the round. May be empty.
 */

$length = mb_strlen($title);
$size = $length <= 8 ? '' : ($length <= 15 ? ' scr__title--m' : ' scr__title--l');
$plain ??= false;

$leftHtml = '';
foreach ($left as $i => $tag) {
    $leftHtml .= '<span class="feed__chip">' . ($live && $i === 0 ? '<span class="feed__rec"></span>' : '') . e($tag) . '</span>';
}
if (!$plain) {
    $leftHtml = '<span class="scr__chips scr__chips--left">' . $leftHtml . '</span>';
}
?>
<header class="scr__view<?= e($plain ? '' : ' scr__view--shade') ?><?= e($tall ? ' scr__view--tall' : '') ?>">
  <figure class="feed<?= e(($portrait ?? false) ? ' feed--portrait' : '') ?>">
    <?= $view->art($art, $alt, 'feed__art') ?>
    <div class="feed__hud" aria-hidden="true">
      <?= $leftHtml ?>

      <span class="feed__chip"><?= e($feed) ?></span>
      <span class="scr__chips<?= e($plain ? '' : ' scr__chips--stack') ?>"><?php if (($mark ?? '') !== ''): ?><span class="feed__chip feed__chip--mark"><?= e($mark) ?></span><?php endif ?><?php foreach ($right as $tag): ?><span class="feed__chip"><?= e($tag) ?></span><?php endforeach ?></span>
    </div>
  </figure>
  <h1 class="scr__title<?= e($size) ?>"><?= e($title) ?></h1>
<?php if ($spoken !== ''): ?>
  <p class="sr-only"><?= e($spoken) ?></p>
<?php endif ?>
</header>
