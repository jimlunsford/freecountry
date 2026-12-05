<?php

declare(strict_types=1);

/**
 * Art framed as a scope or drone feed: scanlines, corner brackets, a reticle and HUD chips.
 *
 * The chips are decoration, so screen readers skip them. The art's alt text carries the meaning.
 *
 * @var \FreeCountry\View\View $view
 * @var string $art Art name, like "scene-town".
 * @var string $alt What the art shows. Required.
 * @var list<string> $hud Up to four chips: top left, top right, bottom left, bottom right.
 * @var bool $live Adds the red "recording" square to the first chip.
 * @var bool $portrait The art is a square portrait: shown whole, centered, not cropped to the feed.
 */

if (count($hud) > 4) {
    throw new InvalidArgumentException('The feed has room for four HUD chips.');
}
?>
<figure class="<?= e($portrait ? 'feed feed--portrait' : 'feed') ?>">
  <?= $view->art($art, $alt, 'feed__art') ?>
<?php if ($hud !== []): ?>
  <div class="feed__hud" aria-hidden="true">
<?php foreach ($hud as $index => $chip): ?>
    <span class="feed__chip"><?php if ($live && $index === 0): ?><span class="feed__rec"></span><?php endif ?><?= e($chip) ?></span>
<?php endforeach ?>
  </div>
<?php endif ?>
</figure>
