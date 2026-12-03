<?php

declare(strict_types=1);

/**
 * The front door: the town on the feed, the intro story and the way in.
 *
 * @var \FreeCountry\View\View $view
 * @var array{id: string, title: string, paragraphs: list<string>} $intro
 * @var string $feedTime
 * @var string $feedZone
 */
?>
<?= $view->scene([
    'kicker' => 'Columbus, Indiana',
    'heading' => 'Free Country',
    'art' => 'scene-town',
    'artAlt' => 'A small town at dusk. Smoke rises behind the rooftops.',
    'hud' => ['Live', 'Feed 01', 'Columbus IN', $feedTime . ' ' . $feedZone],
    'live' => true,
    'title' => $intro['title'],
    'paragraphs' => $intro['paragraphs'],
    'actions' => [
        ['label' => 'Join the resistance', 'disabled' => true, 'primary' => true, 'note' => 'Opens soon'],
        ['label' => 'Log in', 'disabled' => true, 'note' => 'Opens soon'],
    ],
]) ?>
