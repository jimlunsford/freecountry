<?php

declare(strict_types=1);

/**
 * Sign-up step 1: the invite code.
 *
 * @var \FreeCountry\View\View $view
 * @var array{kind: string, text: string}|null $flash
 * @var int $stepNumber
 * @var int $stepCount
 * @var array<string, string> $values
 * @var array<string, string> $errors
 */
?>
<section class="form-page">
<?= $view->render('partials/form-head', [
    'kicker' => sprintf('Enlist: step %d of %d', $stepNumber, $stepCount),
    'heading' => 'Invite code',
    'flash' => $flash,
]) ?>
  <div class="story">
    <p>Free Country is invite-only while we build it. To enlist, you need a code from someone who has one.</p>
  </div>
  <form class="form" method="post" action="/enlist" novalidate>
    <?= $view->csrfField() ?>
    <input type="hidden" name="step" value="invite">
<?= $view->render('partials/field', [
    'id' => 'enlist-code',
    'name' => 'code',
    'label' => 'Invite code',
    'type' => 'text',
    'value' => $values['code'] ?? '',
    'autocomplete' => 'off',
    'help' => 'It looks like 7KQ2-M9XD-3RTA. Capitals and dashes don\'t matter.',
    'error' => $errors['code'] ?? null,
    'attrs' => ['autocapitalize' => 'characters', 'spellcheck' => 'false'],
]) ?>
    <button class="btn btn--primary" type="submit">Next</button>
  </form>
  <ul class="link-list">
    <li><a href="/login">Already enlisted? Log in</a></li>
  </ul>
</section>
