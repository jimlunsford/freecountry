<?php

declare(strict_types=1);

/**
 * Log in by email and password.
 *
 * @var \FreeCountry\View\View $view
 * @var array{kind: string, text: string}|null $flash
 * @var string $email
 * @var bool $remember
 * @var string|null $error
 */
?>
<section class="form-page">
<?= $view->render('partials/form-head', ['kicker' => 'Report in', 'heading' => 'Log in', 'flash' => $flash]) ?>
<?php if ($error !== null): ?>
<?= $view->render('partials/notice', ['kind' => 'alert', 'text' => $error]) ?>
<?php endif ?>
  <form class="form" method="post" action="/login" novalidate>
    <?= $view->csrfField() ?>
<?= $view->render('partials/field', [
    'id' => 'login-email',
    'name' => 'email',
    'label' => 'Email',
    'type' => 'email',
    'value' => $email,
    'autocomplete' => 'email',
    'attrs' => ['inputmode' => 'email', 'autocapitalize' => 'none', 'spellcheck' => 'false'],
]) ?>
<?= $view->render('partials/password', [
    'id' => 'login-password',
    'label' => 'Password',
    'autocomplete' => 'current-password',
]) ?>
    <div class="check">
      <input class="check__input" id="login-remember" name="remember" type="checkbox" value="1"<?php if ($remember): ?> checked<?php endif ?>>
      <label class="check__label" for="login-remember">Keep me logged in on this device for 30 days</label>
    </div>
    <button class="btn btn--primary" type="submit">Log in</button>
  </form>
  <ul class="link-list">
    <li><a href="/forgot">Forgot your password?</a></li>
    <li><a href="/enlist">New here? Enlist</a></li>
  </ul>
</section>
