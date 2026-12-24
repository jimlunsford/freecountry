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
<section class="scr scr--door">
<?= $view->render('partials/door', ['kicker' => 'Report in', 'heading' => 'Reset your password']) ?>
  <div class="scr__day">
  <div class="tells">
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
    <button class="btn btn--primary scr__lead" type="submit">Send the link</button>
  </form>
  </div>
  <ul class="link-list scr__out">
    <li><a href="/login">Back to log in</a></li>
  </ul>
</section>
