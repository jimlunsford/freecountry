<?php

declare(strict_types=1);

/**
 * A post's own page: the post, its replies oldest first, one level deep (decision 70), and the reply
 * box. A reply has no reply box of its own. A deleted post keeps its replies and takes no more.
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

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
if ($refusal !== null) {
    $bodyHtml .= $view->render('partials/notice', ['kind' => 'alert', 'text' => $refusal]);
}
$bodyHtml .= $view->render('partials/net-post', ['card' => $post, 'reply' => false, 'thread' => true]);
$repliesHtml = '';
foreach ($replies as $reply) {
    $repliesHtml .= $view->render('partials/net-post', ['card' => $reply, 'reply' => true, 'thread' => true]);
}
if ($repliesHtml !== '') {
    $bodyHtml .= '<div class="net-replies">' . $repliesHtml . '</div>';
}
$bodyHtml .= $view->render('partials/net-box', ['box' => $box, 'closed' => $closed]);
?>
<?= $view->scene([
    'kicker' => 'Safehouse',
    'heading' => 'Radio net',
    'art' => 'scene-safehouse',
    'artAlt' => 'A boarded-up basement with a cot, a radio set and crates stacked against the wall.',
    'hud' => ['Live', 'Feed 04', 'Radio net', $feedTime . ' ' . $feedZone],
    'bodyHtml' => $bodyHtml,
    'actions' => [
        ['label' => 'Radio net', 'href' => '/net'],
        ['label' => 'Safehouse', 'href' => '/safehouse'],
    ],
]) ?>
