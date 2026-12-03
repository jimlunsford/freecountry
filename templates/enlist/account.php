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
<section class="form-page">
<?= $view->render('partials/form-head', [
    'kicker' => sprintf('Enlist: step %d of %d', $stepNumber, $stepCount),
    'heading' => 'Email and password',
    'flash' => $flash,
]) ?>
  <div class="story">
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
    <button class="btn btn--primary" type="submit">Next</button>
  </form>
  <ul class="link-list">
    <li><a href="/enlist?step=invite">Back</a></li>
  </ul>
</section>
