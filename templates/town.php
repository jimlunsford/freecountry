<?php

declare(strict_types=1);

/**
 * The first screen after login. A placeholder until the town opens in the next phase.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Account\Player $player
 * @var string $feedTime
 * @var string $feedZone
 */
?>
<?= $view->scene([
    'kicker' => 'Columbus, Indiana',
    'heading' => $player->name,
    'art' => 'scene-town',
    'artAlt' => 'A small town at dusk. Smoke rises behind the rooftops.',
    'hud' => ['Live', 'Feed 01', 'Columbus IN', $feedTime . ' ' . $feedZone],
    'live' => true,
    'title' => 'Background: ' . $player->background->label(),
    'paragraphs' => [
        $player->background->line(),
        'You\'re enlisted. The town opens in the next phase of the build. Check back soon.',
    ],
    'actions' => [
        ['label' => 'Log out', 'post' => '/logout'],
    ],
]) ?>
