<?php

declare(strict_types=1);

/**
 * About the game and who makes it.
 *
 * @var \FreeCountry\View\View $view
 */
?>
<article class="scr scr--door">
<?= $view->render('partials/door', ['kicker' => 'Free Country', 'heading' => 'About']) ?>
  <div class="scr__day prose">
  <p>Free Country is a free game you play in your browser, a few minutes a day.</p>
  <p>A coalition has invaded the United States. You're a local in Columbus, Indiana, and you join the resistance. Patrol once a day, gear up, and help take the town back street by street.</p>
  <p>A <a href="https://phoenix233.com">Phoenix 2:33 LLC</a> Project by <a href="https://jimlunsford.com">Jim Lunsford</a>.</p>
  <p>It's still being built, so sign-up is by invite only for now.</p>
  <h2>Contact</h2>
  <p>Questions, bugs or ideas: <a href="mailto:support@freecountrygame.com">support@freecountrygame.com</a></p>
  </div>
</article>
