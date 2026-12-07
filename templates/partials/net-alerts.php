<?php

declare(strict_types=1);

/**
 * New replies under the player's posts, first on the net (decision 78): each post with new replies,
 * how many, linked to its page. Opening the net marks them seen.
 *
 * @var \FreeCountry\View\View $view
 * @var list<array{href: string, count: int, words: string}> $alerts The post with the newest reply first.
 */
?>
<section class="panel net-alerts" aria-labelledby="net-alerts-title">
  <div class="panel__head"><h2 class="label" id="net-alerts-title">New replies</h2></div>
  <ul class="net-alerts__list">
<?php foreach ($alerts as $alert): ?>
    <li>
      <a class="net-alerts__item" href="<?= e($alert['href']) ?>">
        <span class="net-alerts__count"><?= e(sprintf($alert['count'] === 1 ? '%d new reply' : '%d new replies', $alert['count'])) ?></span>
        <span class="net-alerts__post"><?= e($alert['words']) ?></span>
      </a>
    </li>
<?php endforeach ?>
  </ul>
</section>
