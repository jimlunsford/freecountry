<?php

declare(strict_types=1);

/**
 * The error page. Says what happened in plain words. Never shows error details.
 *
 * @var \FreeCountry\View\View $view
 * @var int $status
 * @var string $heading
 * @var string $message
 * @var string|null $reference The code that finds this error in the log.
 */

$referenceHtml = $reference === null
    ? ''
    : '<p class="scene__reference">Reference: <code>' . e($reference) . '</code></p>';
?>
<?= $view->scene([
    'kicker' => 'Error ' . $status,
    'heading' => $heading,
    'art' => 'missing',
    'artAlt' => 'No signal.',
    'hud' => ['Feed down', 'Err ' . $status],
    'paragraphs' => [$message],
    'bodyHtml' => $referenceHtml,
    'actions' => [
        ['label' => 'Back to the front door', 'href' => '/', 'primary' => true],
    ],
]) ?>
