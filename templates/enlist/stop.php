<?php

declare(strict_types=1);

/**
 * Shown to anyone who gave an age under 13. Nothing they typed was kept.
 *
 * @var \FreeCountry\View\View $view
 */
?>
<section class="scr scr--door">
<?= $view->render('partials/door', ['kicker' => 'Enlist', 'heading' => 'Sorry']) ?>
  <div class="scr__day">
  <div class="tells">
    <p>You need to be 13 or older to play Free Country.</p>
    <p>We didn't keep anything you typed.</p>
  </div>
  <a class="btn" href="/">Back to the front page</a>
  </div>
</section>
