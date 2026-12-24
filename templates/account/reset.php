<?php

declare(strict_types=1);

/**
 * Pick a new password with a reset link.
 *
 * @var \FreeCountry\View\View $view
 * @var bool $valid
 * @var string|null $error
 * @var int $passwordMin
 */
?>
<section class="scr scr--door">
<?= $view->render('partials/door', ['kicker' => 'Report in', 'heading' => $valid ? 'Pick a new password' : 'Link expired']) ?>
  <div class="scr__day">
<?php if ($valid): ?>
  <form class="form" method="post" action="/reset" novalidate>
    <?= $view->csrfField() ?>
<?= $view->render('partials/password', [
    'id' => 'reset-password',
    'label' => 'New password',
    'autocomplete' => 'new-password',
    'help' => sprintf('At least %d characters. A few words with spaces between them works well.', $passwordMin),
    'error' => $error,
]) ?>
    <p class="field__help">Saving it logs you out on every device.</p>
    <button class="btn btn--primary scr__lead" type="submit">Save the new password</button>
  </form>
<?php else: ?>
  <div class="tells">
    <p>That link has expired or was already used. Reset links work once, for one hour.</p>
  </div>
  <a class="btn btn--primary scr__lead" href="/forgot">Get a new link</a>
<?php endif ?>
  </div>
</section>
