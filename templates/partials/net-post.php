<?php

declare(strict_types=1);

/**
 * One post or reply on the radio net: the player's name, linked to their page, when it went out, the
 * text, the reactions with their counts and, for a post, its replies, linked to its page. An event
 * post is marked as from the game. A deleted or removed post shows only its line, in its place.
 *
 * Each reaction is a form. The button says whether it's the player's with aria-pressed and a check
 * mark, never color alone. Delete opens a confirm page, never a JavaScript dialog.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\View\PostCard $card
 * @var bool $reply True for a reply under its post.
 * @var bool $thread True on the post's own page: its replies show under it, so the count isn't a link.
 */

$classes = 'post' . ($reply ? ' post--reply' : '') . ($card->event ? ' post--event' : '');
$replies = $card->replies ?? 0;
$repliesLabel = match (true) {
    $replies === 0 => 'Reply',
    $replies === 1 => '1 reply',
    default => sprintf('%d replies', $replies),
};
?>
<article class="<?= e($classes) ?>" id="<?= e($card->anchor()) ?>">
<?php if ($card->words === null): ?>
  <p class="post__gone"><?= e($card->status) ?></p>
<?php else: ?>
  <header class="post__head">
<?php if ($card->name !== null && $card->playerHref !== null): ?>
    <a class="post__name" href="<?= e($card->playerHref) ?>"><?= e($card->name) ?></a>
<?php endif ?>
<?php if ($card->event): ?>
    <span class="badge">From the game</span>
<?php endif ?>
    <time class="post__when" datetime="<?= e($card->datetime) ?>"><?= e($card->when) ?></time>
  </header>
  <p class="post__text"><?= $view->postText($card->words) ?></p>
<?php if ($card->status !== null): ?>
  <p class="post__note"><?= e($card->status) ?></p>
<?php endif ?>
<?php endif ?>
<?php if ($card->reactions !== [] || $card->replies !== null || $card->delete !== null): ?>
  <div class="post__foot">
<?php if ($card->reactions !== []): ?>
    <ul class="reacts" aria-label="Reactions">
<?php foreach ($card->reactions as $reaction): ?>
      <li>
        <form method="post" action="<?= e($card->reactAction()) ?>">
          <?= $view->csrfField() ?>
          <input type="hidden" name="reaction" value="<?= e($reaction['id']) ?>">
          <input type="hidden" name="had" value="<?= e($card->had) ?>">
          <input type="hidden" name="back" value="<?= e($card->back) ?>">
          <button class="react" type="submit" aria-pressed="<?= e($reaction['mine'] ? 'true' : 'false') ?>">
            <span class="react__mark" aria-hidden="true"></span>
            <span class="react__word"><?= e($reaction['label']) ?></span>
            <span class="react__count"><span class="sr-only">, </span><?= e($reaction['count']) ?></span>
          </button>
        </form>
      </li>
<?php endforeach ?>
    </ul>
<?php endif ?>
<?php if ($card->replies !== null || $card->delete !== null): ?>
    <p class="post__links">
<?php if ($card->replies !== null && $thread): ?>
      <span class="post__replies"><?= e($replies === 0 ? 'No replies yet' : $repliesLabel) ?></span>
<?php elseif ($card->replies !== null): ?>
      <a class="post__replies" href="<?= e($card->href()) ?>"><?= e($repliesLabel) ?></a>
<?php endif ?>
<?php if ($card->delete !== null): ?>
      <a class="post__delete" href="<?= e($card->delete) ?>">Delete</a>
<?php endif ?>
    </p>
<?php endif ?>
  </div>
<?php endif ?>
</article>
