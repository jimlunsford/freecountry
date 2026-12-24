<?php

declare(strict_types=1);

/**
 * After asking for a reset link. Reads the same whether or not the address has an account.
 *
 * @var \FreeCountry\View\View $view
 * @var string $email
 */
?>
<section class="scr scr--door">
<?= $view->render('partials/door', ['kicker' => 'Report in', 'heading' => 'Check your email']) ?>
  <div class="scr__day">
  <div class="tells">
    <p>If an account uses <strong><?= e($email) ?></strong>, a reset link is on its way. It works once, for one hour.</p>
    <p>Nothing there after a few minutes? Check your spam folder, or ask again.</p>
  </div>
  </div>
  <ul class="link-list scr__out">
    <li><a href="/forgot">Ask again</a></li>
    <li><a href="/login">Back to log in</a></li>
  </ul>
</section>
