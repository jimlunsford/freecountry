<?php

declare(strict_types=1);

/**
 * The radio net (decision 86), on the safehouse's art, the same room. A desktop keeps the picture, the
 * new replies and the write box on the left while the posts go by on the right. Top to bottom:
 * new replies, when there are any; the write box with Send, or the before-briefing line in its
 * place; the All and Following tabs; the posts, newest first, a page at a time, with a link to older
 * posts; then the way back, and the Bonumark line, small and muted.
 *
 * @var \FreeCountry\View\View $view
 * @var array{kind: string, text: string}|null $flash
 * @var list<array{href: string, count: int, words: string}> $alerts
 * @var \FreeCountry\View\WriteBox|null $box
 * @var string|null $closed The before-briefing line, or null.
 * @var bool $following True on the Following tab.
 * @var list<\FreeCountry\View\PostCard> $posts
 * @var string|null $empty The tab's line when it has no posts.
 * @var string|null $older The next page's address, or null on the last.
 * @var string|null $newest The first page's address, when this isn't it.
 * @var string $bonumark About's Bonumark line.
 * @var string $feedTime
 * @var string $feedZone
 */

use FreeCountry\View\NetPaths;

?>
<div class="scr scr--shelf scr--net">
  <div class="scr__side">
    <?= $view->render('partials/view', ['title' => 'Radio net', 'art' => 'scene-safehouse', 'alt' => 'A boarded-up basement with a cot, a radio set and crates stacked against the wall.', 'left' => ['Live', 'Safehouse'], 'feed' => 'Feed 04', 'right' => ['Radio net', $feedTime . ' ' . $feedZone], 'live' => false, 'tall' => false, 'spoken' => 'Safehouse']) ?>
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
<?php if ($alerts !== []): ?>
    <?= $view->render('partials/net-alerts', ['alerts' => $alerts]) ?>
<?php endif ?>
    <?= $view->render('partials/net-box', ['box' => $box, 'closed' => $closed]) ?>
  </div>
  <div class="scr__shelf">
    <?= $view->render('net/list', [
        'tabs' => [
            ['label' => 'All', 'href' => NetPaths::net(), 'current' => !$following],
            ['label' => 'Following', 'href' => NetPaths::net(true), 'current' => $following],
        ],
        'posts' => $posts,
        'empty' => $empty,
        'older' => $older,
        'newest' => $newest,
    ]) ?>
    <div class="scr__go scr__go--snug">
      <?= $view->render('partials/button', ['b' => ['label' => 'Safehouse', 'href' => '/safehouse'], 'class' => 'btn--compact', 'index' => '01']) ?>
      <?= $view->render('partials/button', ['b' => ['label' => 'Town', 'href' => '/town'], 'class' => 'btn--compact', 'index' => '02']) ?>
    </div>
    <?= $view->render('net/credit', ['line' => $bonumark]) ?>
  </div>
</div>
