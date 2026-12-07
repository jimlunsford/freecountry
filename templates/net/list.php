<?php

declare(strict_types=1);

/**
 * A list of posts, newest first, a page at a time: the tabs over it, when it has them, the posts or
 * the empty line, then the links to older posts and back to the newest.
 *
 * @var \FreeCountry\View\View $view
 * @var list<array{label: string, href: string, current: bool}> $tabs Empty for none.
 * @var list<\FreeCountry\View\PostCard> $posts
 * @var string|null $empty The line for no posts, or null.
 * @var string|null $older
 * @var string|null $newest
 */
?>
<?php if ($tabs !== []): ?>
<nav class="net-tabs" aria-label="Posts to show">
<?php foreach ($tabs as $tab): ?>
  <a class="net-tabs__tab" href="<?= e($tab['href']) ?>" aria-current="<?= e($tab['current'] ? 'page' : 'false') ?>"><?= e($tab['label']) ?></a>
<?php endforeach ?>
</nav>
<?php endif ?>
<div class="net-posts">
<?php foreach ($posts as $card): ?>
  <?= $view->render('partials/net-post', ['card' => $card, 'reply' => false, 'thread' => false]) ?>
<?php endforeach ?>
<?php if ($posts === [] && $empty !== null): ?>
  <p class="net-empty"><?= e($empty) ?></p>
<?php endif ?>
</div>
<?php if ($older !== null || $newest !== null): ?>
<nav class="net-paging" aria-label="Pages">
<?php if ($older !== null): ?>
  <a class="btn btn--compact" href="<?= e($older) ?>"><span class="btn__label"><span>Older posts</span></span></a>
<?php endif ?>
<?php if ($newest !== null): ?>
  <a class="btn btn--compact" href="<?= e($newest) ?>"><span class="btn__label"><span>Newest posts</span></span></a>
<?php endif ?>
</nav>
<?php endif ?>
