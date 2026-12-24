<?php

declare(strict_types=1);

/**
 * A post's own page: the post, the reply box under it, then its replies oldest first, one level deep
 * (decision 70). A reply has no reply box of its own. A deleted post keeps its replies and takes no more.
 *
 * @var \FreeCountry\View\View $view
 * @var array{kind: string, text: string}|null $flash
 * @var \FreeCountry\View\PostCard $post
 * @var list<\FreeCountry\View\PostCard> $replies
 * @var \FreeCountry\View\WriteBox|null $box
 * @var string|null $closed The before-briefing line, or null.
 * @var string|null $refusal Why a reply was refused, when the post can't take one now.
 * @var string $feedTime
 * @var string $feedZone
 */
// With no replies there's no list, so the page is the plain kind: the picture, and the post beside it.
$shelf = $replies !== [];
$waysOutHtml = '<div class="scr__go scr__go--snug">'
    . $view->render('partials/button', ['b' => ['label' => 'Radio net', 'href' => '/net'], 'class' => 'btn--compact', 'index' => '01'])
    . $view->render('partials/button', ['b' => ['label' => 'Safehouse', 'href' => '/safehouse'], 'class' => 'btn--compact', 'index' => '02'])
    . '</div>';
$pictureHtml = $view->render('partials/view', ['title' => 'Radio net', 'art' => 'scene-safehouse', 'alt' => 'A boarded-up basement with a cot, a radio set and crates stacked against the wall.', 'left' => ['Live', 'Safehouse'], 'feed' => 'Feed 04', 'right' => ['Radio net', $feedTime . ' ' . $feedZone], 'live' => false, 'tall' => false, 'spoken' => 'Safehouse']);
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
<?php if ($refusal !== null): ?>
    <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => $refusal]) ?>
<?php endif ?>
    <?= $view->render('partials/net-post', ['card' => $post, 'reply' => false, 'thread' => true]) ?>
    <?= $view->render('partials/net-box', ['box' => $box, 'closed' => $closed]) ?>
<?php if (!$shelf): ?>
    <?= $waysOutHtml ?>
<?php endif ?>
  </div>
<?php if ($shelf): ?>
  <div class="scr__shelf">
    <div class="net-replies">
<?php foreach ($replies as $reply): ?>
      <?= $view->render('partials/net-post', ['card' => $reply, 'reply' => true, 'thread' => true]) ?>
<?php endforeach ?>
    </div>
    <?= $waysOutHtml ?>
  </div>
<?php endif ?>
</div>
