<?php

declare(strict_types=1);

/**
 * The top of a page at the front door: the town under occupation and the page's name.
 *
 * On a phone the picture is a band with the name on it. On a desktop it fills one side of the
 * window and stays put, and the name heads the column beside it.
 *
 * @var \FreeCountry\View\View $view
 * @var string $kicker The tag on the picture: "Report in", "Enlist: step 2 of 5".
 * @var string $heading
 */

$long = mb_strlen($heading) > 8;
?>
<figure class="feed door__pic">
  <?= $view->art('poster-landing', '', 'feed__art') ?>
  <div class="feed__hud" aria-hidden="true">
    <span class="feed__chip"><?= e($kicker) ?></span>
  </div>
</figure>
<div class="door__name">
  <h1 class="door__title<?= e($long ? ' door__title--long' : '') ?>"><?= e($heading) ?></h1>
  <p class="sr-only"><?= e($kicker) ?></p>
</div>
