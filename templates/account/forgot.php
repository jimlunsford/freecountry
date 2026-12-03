<?php

declare(strict_types=1);

/**
 * Ask for a password reset link.
 *
 * @var \FreeCountry\View\View $view
 * @var string $email
 * @var string|null $error
 */
?>
<section class="form-page">
<?= $view->render('partials/form-head', ['kicker' => 'Report in', 'heading' => 'Reset your password']) ?>
  <div class="story">
    <p>Enter the email you signed up with. We'll send a link to pick a new password.</p>
  </div>
  <form class="form" method="post" action="/forgot" novalidate>
    <?= $view->csrfField() ?>
<?= $view->render('partials/field', [
    'id' => 'forgot-email',
    'name' => 'email',
    'label' => 'Email',
    'type' => 'email',
    'value' => $email,
    'autocomplete' => 'email',
    'error' => $error,
    'attrs' => ['inputmode' => 'email', 'autocapitalize' => 'none', 'spellcheck' => 'false'],
]) ?>
    <button class="btn btn--primary" type="submit">Send the link</button>
  </form>
  <ul class="link-list">
    <li><a href="/login">Back to log in</a></li>
  </ul>
</section>
