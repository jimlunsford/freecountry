<?php

declare(strict_types=1);

/**
 * A fight's moves as big buttons, in one form. Attack leads, four moves share two columns, and
 * Fight it out sits apart at the bottom. Attack is rust. When only one move is on, as in the guided
 * fight, that one is.
 *
 * The form posts to $action with $fields: a patrol's serial and the round, or the story's, so a
 * resent form or a second tab can't play a round twice. A move that can't be played now, like
 * Bandage at full health, is disabled and says why.
 *
 * @var \FreeCountry\View\View $view
 * @var string $action Where the form posts, like "/patrol/move".
 * @var array<string, string|int> $fields Hidden fields, like the patrol's serial and the round.
 * @var list<array{move: \FreeCountry\Game\Combat\Move, allowed: bool, note: string}> $moves
 */

use FreeCountry\Game\Combat\Move;

$buttons = [];
$on = array_values(array_filter($moves, static fn (array $item): bool => $item['allowed']));
$only = count($on) === 1 ? $on[0]['move'] : null;
foreach ($moves as $item) {
    $move = $item['move'];
    $class = match ($move) {
        Move::Attack => 'btn scr__lead moves__lead',
        Move::FightItOut => 'btn scr__line moves__auto',
        default => 'btn tile',
    } . ($move === ($only ?? Move::Attack) ? ' btn--primary' : '');
    $buttons[$move->value] = '<button class="' . e($class) . '" type="submit" name="move" value="' . e($move->value) . '"'
        . ($item['allowed'] ? '' : ' disabled') . '>'
        . '<span class="btn__label"><span>' . e($move->label()) . '</span>'
        . ($item['note'] === '' ? '' : '<span class="btn__note">' . e($item['note']) . '</span>')
        . '</span></button>';
}
$autoHtml = $buttons[Move::FightItOut->value] ?? '';
unset($buttons[Move::FightItOut->value]);
$gridHtml = implode("\n    ", $buttons);
?>
<form class="moves" method="post" action="<?= e($action) ?>" aria-label="Your move">
  <?= $view->csrfField() ?>
<?php foreach ($fields as $fieldName => $fieldValue): ?>
  <input type="hidden" name="<?= e($fieldName) ?>" value="<?= e($fieldValue) ?>">
<?php endforeach ?>
  <div class="moves__grid">
    <?= $gridHtml ?>
  </div>
  <div class="moves__apart">
    <?= $autoHtml ?>
  </div>
</form>
