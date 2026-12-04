<?php

declare(strict_types=1);

/**
 * An event on patrol: its title, its scene and its choices.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\PlayerState $state
 * @var \FreeCountry\Game\Patrol\Patrol $patrol
 * @var array{id: string, title: string, text: list<string>, choices: list<array{id: string, label: string, text: list<string>, sometimes: list<string>}>} $event
 * @var string $artAlt
 * @var array{kind: string, text: string}|null $flash
 * @var string $feedTime
 * @var string $feedZone
 */

$actions = [];
foreach ($event['choices'] as $choice) {
    $actions[] = [
        'label' => $choice['label'],
        'post' => '/patrol/choice',
        'fields' => ['patrol' => (string) $patrol->serial, 'choice' => $choice['id']],
    ];
}
?>
<?= $view->scene([
    'kicker' => $patrol->risk->title(),
    'heading' => $event['title'],
    'art' => 'scene-event',
    'artAlt' => $artAlt,
    'hud' => ['Live', 'Feed 02', 'Columbus IN', $feedTime . ' ' . $feedZone],
    'live' => true,
    'paragraphs' => $event['text'],
    'bodyHtml' => $flash === null ? '' : $view->render('partials/notice', $flash),
    'actions' => $actions,
]) ?>
