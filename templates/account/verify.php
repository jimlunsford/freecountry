<?php

declare(strict_types=1);

/**
 * The confirmation link lands here. One press confirms the email. A link that was already used
 * says so and offers the login page. A link that expired or never existed says it expired.
 *
 * @var \FreeCountry\View\View $view
 * @var string $link One of the Accounts::LINK_* values.
 */

use FreeCountry\Account\Accounts;

$heading = match ($link) {
    Accounts::LINK_READY => 'Confirm your email',
    Accounts::LINK_CONFIRMED => 'Already confirmed',
    default => 'Link expired',
};
?>
<section class="scr scr--door">
<?= $view->render('partials/door', ['kicker' => 'Enlist', 'heading' => $heading]) ?>
  <div class="scr__day">
<?php if ($link === Accounts::LINK_READY): ?>
  <div class="tells">
    <p>One more step. Press the button to confirm your email address.</p>
  </div>
  <form class="form" method="post" action="/verify">
    <?= $view->csrfField() ?>
    <button class="btn btn--primary scr__lead" type="submit">Confirm my email</button>
  </form>
<?php elseif ($link === Accounts::LINK_CONFIRMED): ?>
  <div class="tells">
    <p>Your email is already confirmed. Log in.</p>
  </div>
  <a class="btn btn--primary scr__lead" href="/login">Log in</a>
<?php else: ?>
  <div class="tells">
    <p>That link has expired, or a newer email replaced it. Links work for 24 hours, and only the newest one works.</p>
    <p>Log in with your email and password, and we'll offer to send a new link.</p>
  </div>
  <a class="btn btn--primary scr__lead" href="/login">Log in</a>
<?php endif ?>
  </div>
</section>
