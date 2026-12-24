<?php

declare(strict_types=1);

/**
 * Sign-up step 2: email and password.
 *
 * @var \FreeCountry\View\View $view
 * @var array{kind: string, text: string}|null $flash
 * @var int $stepNumber
 * @var int $stepCount
 * @var array<string, string> $values
 * @var array<string, string> $errors
 * @var int $passwordMin
 */
?>
<section class="scr scr--door">
<?= $view->render('partials/door', [
    'kicker' => sprintf('Enlist: step %d of %d', $stepNumber, $stepCount),
    'heading' => 'Email and password',
]) ?>
  <div class="scr__day">
<?php if ($flash !== null): ?>
<?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
  <div class="tells">
    <p>You log in with your email. We send a link to it to make sure it's yours.</p>
  </div>
  <form class="form" method="post" action="/enlist" novalidate>
    <?= $view->csrfField() ?>
    <input type="hidden" name="step" value="account">
<?= $view->render('partials/field', [
    'id' => 'enlist-email',
    'name' => 'email',
    'label' => 'Email',
    'type' => 'email',
    'value' => $values['email'] ?? '',
    'autocomplete' => 'email',
    'error' => $errors['email'] ?? null,
    'attrs' => ['inputmode' => 'email', 'autocapitalize' => 'none', 'spellcheck' => 'false'],
]) ?>
<?= $view->render('partials/password', [
    'id' => 'enlist-password',
    'label' => 'Password',
    'autocomplete' => 'new-password',
    'help' => sprintf('At least %d characters. A few words with spaces between them works well.', $passwordMin),
    'error' => $errors['password'] ?? null,
]) ?>
    <button class="btn btn--primary scr__lead" type="submit">Next</button>
  </form>
  </div>
  <ul class="link-list scr__out">
    <li><a href="/enlist?step=invite">Back</a></li>
  </ul>
</section>
