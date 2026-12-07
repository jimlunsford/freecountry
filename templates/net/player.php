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

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
if (!$self) {
    $bodyHtml .= $view->render('net/follow', $follow);
}
$bodyHtml .= $view->render('net/list', [
    'tabs' => [],
    'posts' => $posts,
    'empty' => null,
    'older' => $older,
    'newest' => $newest,
]);
?>
<?= $view->scene([
    'kicker' => 'Radio net',
    'heading' => $name,
    'art' => 'scene-safehouse',
    'artAlt' => 'A boarded-up basement with a cot, a radio set and crates stacked against the wall.',
    'hud' => ['Live', 'Feed 04', 'Radio net', $feedTime . ' ' . $feedZone],
    'bodyHtml' => $bodyHtml,
    'actions' => [
        ['label' => 'Radio net', 'href' => '/net'],
        ['label' => 'Safehouse', 'href' => '/safehouse'],
    ],
]) ?>
