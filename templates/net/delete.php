<?php

declare(strict_types=1);

/**
 * Ask before deleting the player's own post or reply (decision 80). No editing: to fix one, delete it
 * and send it again. A deleted post keeps its replies, and its reactions go.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\View\PostCard $post
 * @var string $action
 * @var string $back The page to go back to.
 * @var bool $isReply
 * @var string $feedTime
 * @var string $feedZone
 */

$what = $isReply ? 'reply' : 'post';
?>
<div class="scr scr--net">
  <?= $view->render('partials/view', ['title' => sprintf('Delete this %s?', $what), 'art' => 'scene-safehouse', 'alt' => 'A boarded-up basement with a cot, a radio set and crates stacked against the wall.', 'left' => ['Live', 'Radio net'], 'feed' => 'Feed 04', 'right' => ['Radio net', $feedTime . ' ' . $feedZone], 'live' => false, 'tall' => false, 'spoken' => 'Radio net']) ?>
  <div class="scr__day">
    <div class="tells"><p><?= e(sprintf('Its words go for good. There is no editing: to fix a %s, delete it and send it again.', $what)) ?></p></div>
    <?= $view->render('partials/net-post', ['card' => $post, 'reply' => false, 'thread' => true]) ?>
    <div class="scr__go scr__go--snug">
      <?= $view->render('partials/button', ['b' => ['label' => 'Delete', 'post' => $action, 'fields' => ['back' => $back], 'primary' => true], 'class' => 'scr__lead', 'index' => '01']) ?>
      <?= $view->render('partials/button', ['b' => ['label' => 'Keep it', 'href' => $back], 'class' => 'btn--compact scr__wide', 'index' => '02']) ?>
    </div>
  </div>
</div>
