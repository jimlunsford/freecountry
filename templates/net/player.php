<?php

declare(strict_types=1);

/**
 * A player's page, from a name on the net: their name, Follow or Following, and their posts, newest
 * first, a page at a time. The player's own page has no Follow button. Prompt 2 builds it into the
 * full service record.
 *
 * @var \FreeCountry\View\View $view
 * @var array{kind: string, text: string}|null $flash
 * @var string $name
 * @var bool $self True on the player's own page.
 * @var array{action: string, following: bool, label: string, back: string} $follow
 * @var list<\FreeCountry\View\PostCard> $posts
 * @var string|null $older
 * @var string|null $newest
 * @var string $feedTime
 * @var string $feedZone
 */

// With no posts there's no list, so the page is the plain kind: the picture, and what you can do beside it.
$shelf = $posts !== [] || $newest !== null;
$waysOutHtml = '<div class="scr__go scr__go--snug">'
    . $view->render('partials/button', ['b' => ['label' => 'Radio net', 'href' => '/net'], 'class' => 'btn--compact', 'index' => '01'])
    . $view->render('partials/button', ['b' => ['label' => 'Safehouse', 'href' => '/safehouse'], 'class' => 'btn--compact', 'index' => '02'])
    . '</div>';
$pictureHtml = $view->render('partials/view', ['title' => $name, 'art' => 'scene-safehouse', 'alt' => 'A boarded-up basement with a cot, a radio set and crates stacked against the wall.', 'left' => ['Live', 'Radio net'], 'feed' => 'Feed 04', 'right' => ['Radio net', $feedTime . ' ' . $feedZone], 'live' => false, 'tall' => false, 'spoken' => 'Radio net']);
?>
<div class="scr scr--net<?= e($shelf ? ' scr--shelf' : '') ?>">
<?php if (!$shelf): ?>
  <?= $pictureHtml ?>
<?php endif ?>
  <div class="<?= e($shelf ? 'scr__side' : 'scr__day') ?>">
<?php if ($shelf): ?>
    <?= $pictureHtml ?>
<?php endif ?>
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
<?php if (!$self): ?>
    <?= $view->render('net/follow', $follow) ?>
<?php endif ?>
<?php if (!$shelf): ?>
    <?= $waysOutHtml ?>
<?php endif ?>
  </div>
<?php if ($shelf): ?>
  <div class="scr__shelf">
    <?= $view->render('net/list', ['tabs' => [], 'posts' => $posts, 'empty' => null, 'older' => $older, 'newest' => $newest]) ?>
    <?= $waysOutHtml ?>
  </div>
<?php endif ?>
</div>
