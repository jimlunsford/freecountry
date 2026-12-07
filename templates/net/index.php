<?php

declare(strict_types=1);

/**
 * The radio net (decision 86): a scene card on the safehouse's art, the same room. Top to bottom:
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

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
if ($alerts !== []) {
    $bodyHtml .= $view->render('partials/net-alerts', ['alerts' => $alerts]);
}
$bodyHtml .= $view->render('partials/net-box', ['box' => $box, 'closed' => $closed]);
$bodyHtml .= $view->render('net/list', [
    'tabs' => [
        ['label' => 'All', 'href' => NetPaths::net(), 'current' => !$following],
        ['label' => 'Following', 'href' => NetPaths::net(true), 'current' => $following],
    ],
    'posts' => $posts,
    'empty' => $empty,
    'older' => $older,
    'newest' => $newest,
]);

$controlsHtml = $view->render('partials/actions', ['actions' => [
    ['label' => 'Safehouse', 'href' => '/safehouse'],
    ['label' => 'Town', 'href' => '/town'],
]]) . $view->render('net/credit', ['line' => $bonumark]);
?>
<?= $view->scene([
    'kicker' => 'Safehouse',
    'heading' => 'Radio net',
    'art' => 'scene-safehouse',
    'artAlt' => 'A boarded-up basement with a cot, a radio set and crates stacked against the wall.',
    'hud' => ['Live', 'Feed 04', 'Radio net', $feedTime . ' ' . $feedZone],
    'bodyHtml' => $bodyHtml,
    'controlsHtml' => $controlsHtml,
]) ?>
