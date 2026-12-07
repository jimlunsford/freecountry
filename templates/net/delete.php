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
$bodyHtml = $view->render('partials/net-post', ['card' => $post, 'reply' => false, 'thread' => true]);
?>
<?= $view->scene([
    'kicker' => 'Radio net',
    'heading' => sprintf('Delete this %s?', $what),
    'art' => 'scene-safehouse',
    'artAlt' => 'A boarded-up basement with a cot, a radio set and crates stacked against the wall.',
    'hud' => ['Live', 'Feed 04', 'Radio net', $feedTime . ' ' . $feedZone],
    'paragraphs' => [sprintf('Its words go for good. There is no editing: to fix a %s, delete it and send it again.', $what)],
    'bodyHtml' => $bodyHtml,
    'actions' => [
        ['label' => 'Delete', 'post' => $action, 'fields' => ['back' => $back], 'primary' => true],
        ['label' => 'Keep it', 'href' => $back],
    ],
]) ?>
