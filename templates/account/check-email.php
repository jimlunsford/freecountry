<?php

declare(strict_types=1);

/**
 * After sign-up, or a login before the email is confirmed. Reads the same whether or not the
 * address already had an account.
 *
 * @var \FreeCountry\View\View $view
 * @var array{kind: string, text: string}|null $flash
 * @var string $email
 */
?>
<section class="scr scr--door">
<?= $view->render('partials/door', ['kicker' => 'Enlist', 'heading' => 'Check your email']) ?>
  <div class="scr__day">
<?php if ($flash !== null): ?>
<?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
  <div class="tells">
<?php if ($email !== ''): ?>
    <p>We sent a message to <strong><?= e($email) ?></strong>. Open the link in it within 24 hours to finish signing up.</p>
<?php else: ?>
    <p>We sent you a message. Open the link in it within 24 hours to finish signing up.</p>
<?php endif ?>
    <p>Nothing there after a few minutes? Check your spam folder, then send it again.</p>
  </div>
<?php if ($email !== ''): ?>
  <form class="form" method="post" action="/check-email">
    <?= $view->csrfField() ?>
    <button class="btn" type="submit">Send it again</button>
  </form>
<?php endif ?>
  </div>
  <ul class="link-list scr__out">
    <li><a href="/login">Log in</a></li>
    <li><a href="/enlist">Wrong email? Start over</a></li>
  </ul>
</section>
