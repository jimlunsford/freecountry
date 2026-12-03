<?php

declare(strict_types=1);

/**
 * The confirmation link lands here. One press confirms the email.
 *
 * @var \FreeCountry\View\View $view
 * @var bool $valid
 */
?>
<section class="form-page">
<?= $view->render('partials/form-head', ['kicker' => 'Enlist', 'heading' => $valid ? 'Confirm your email' : 'Link expired']) ?>
<?php if ($valid): ?>
  <div class="story">
    <p>One more step. Press the button to confirm your email address.</p>
  </div>
  <form class="form" method="post" action="/verify">
    <?= $view->csrfField() ?>
    <button class="btn btn--primary" type="submit">Confirm my email</button>
  </form>
<?php else: ?>
  <div class="story">
    <p>That link has expired or was already used. Links work once, for 24 hours.</p>
    <p>Log in with your email and password, and we'll offer to send a new link.</p>
  </div>
  <a class="btn btn--primary" href="/login">Log in</a>
<?php endif ?>
</section>
