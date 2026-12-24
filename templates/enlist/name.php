<?php

declare(strict_types=1);

/**
 * Sign-up step 3: the player name.
 *
 * @var \FreeCountry\View\View $view
 * @var array{kind: string, text: string}|null $flash
 * @var int $stepNumber
 * @var int $stepCount
 * @var array<string, string> $values
 * @var array<string, string> $errors
 * @var int $nameMin
 * @var int $nameMax
 */
?>
<section class="scr scr--door">
<?= $view->render('partials/door', [
    'kicker' => sprintf('Enlist: step %d of %d', $stepNumber, $stepCount),
    'heading' => 'Your name',
]) ?>
  <div class="scr__day">
<?php if ($flash !== null): ?>
<?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
  <div class="tells">
    <p>This is the name other players see. Your email stays private.</p>
  </div>
  <form class="form" method="post" action="/enlist" novalidate>
    <?= $view->csrfField() ?>
    <input type="hidden" name="step" value="name">
<?= $view->render('partials/field', [
    'id' => 'enlist-name',
    'name' => 'name',
    'label' => 'Player name',
    'type' => 'text',
    'value' => $values['name'] ?? '',
    'autocomplete' => 'nickname',
    'help' => sprintf('%d to %d characters. Letters, numbers, spaces and symbols are fine.', $nameMin, $nameMax),
    'error' => $errors['name'] ?? null,
    'attrs' => ['autocapitalize' => 'words', 'spellcheck' => 'false'],
]) ?>
    <button class="btn btn--primary scr__lead" type="submit">Next</button>
  </form>
  </div>
  <ul class="link-list scr__out">
    <li><a href="/enlist?step=account">Back</a></li>
  </ul>
</section>
