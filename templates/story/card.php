<?php

declare(strict_types=1);

/**
 * One scene card of the story, one a screen: invasion night's, or a briefing's. The card's
 * paragraphs, with the player's background line when the card has one, and its buttons.
 *
 * @var \FreeCountry\View\View $view
 * @var string $kicker Where the player is, like "2 of 7".
 * @var string $heading
 * @var string $art
 * @var string $artAlt
 * @var list<string> $paragraphs
 * @var string|null $label The card's label, when it has one: a closing card's.
 * @var string $extraHtml Rendered panels after the card, like a briefing's order. May be empty.
 * @var list<array{label: string, href?: string, post?: string, name?: string, value?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}> $actions
 * @var array{kind: string, text: string}|null $flash
 * @var string $feedTime
 * @var string $feedZone
 */

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
if ($label !== null) {
    $bodyHtml .= '<p class="label">' . e($label) . '</p>';
}
$bodyHtml .= $extraHtml;
?>
<?= $view->scene([
    'kicker' => $kicker,
    'heading' => $heading,
    'art' => $art,
    'artAlt' => $artAlt,
    'hud' => ['Live', 'Feed 00', 'Columbus IN', $feedTime . ' ' . $feedZone],
    'paragraphs' => $paragraphs,
    'bodyHtml' => $bodyHtml,
    'actions' => $actions,
]) ?>
