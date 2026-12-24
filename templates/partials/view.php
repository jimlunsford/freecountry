<?php

declare(strict_types=1);

/**
 * The picture with the screen's name on it. Takes the place of a scene's kicker, heading and feed.
 *
 * @var string $title
 * @var string $art
 * @var string $alt
 * @var list<string> $left Chips at the top left. The first gets the red square when $live.
 * @var string $feed The chip at the top right.
 * @var list<string> $right Chips at the bottom right.
 * @var string|null $mark A chip in the threat color, before the ones at the bottom right: "Boss".
 * @var bool $live
 * @var bool $tall A taller picture on a desktop, on the screens with little to read under it.
 * @var bool|null $portrait The art is a square portrait: it shows whole, not cropped.
 * @var string $spoken Words for screen readers that only the chips show, like the risk and the round.
 */

$length = mb_strlen($title);
$size = $length <= 8 ? '' : ($length <= 15 ? ' scr__title--m' : ' scr__title--l');
?>
<header class="scr__view scr__view--shade<?= e($tall ? ' scr__view--tall' : '') ?>">
  <figure class="feed<?= e(($portrait ?? false) ? ' feed--portrait' : '') ?>">
    <?= $view->art($art, $alt, 'feed__art') ?>
    <div class="feed__hud" aria-hidden="true">
      <span class="scr__chips scr__chips--left"><?php foreach ($left as $i => $chip): ?><span class="feed__chip"><?php if ($live && $i === 0): ?><span class="feed__rec"></span><?php endif ?><?= e($chip) ?></span><?php endforeach ?></span>
      <span class="feed__chip"><?= e($feed) ?></span>
      <span class="scr__chips scr__chips--stack"><?php if (($mark ?? '') !== ''): ?><span class="feed__chip feed__chip--mark"><?= e($mark) ?></span><?php endif ?><?php foreach ($right as $chip): ?><span class="feed__chip"><?= e($chip) ?></span><?php endforeach ?></span>
    </div>
  </figure>
  <h1 class="scr__title<?= e($size) ?>"><?= e($title) ?></h1>
<?php if ($spoken !== ''): ?>
  <p class="sr-only"><?= e($spoken) ?></p>
<?php endif ?>
</header>
