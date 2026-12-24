<?php

declare(strict_types=1);

/**
 * Short terms for the invite-only build. Full terms come before public sign-up.
 *
 * @var \FreeCountry\View\View $view
 */
?>
<article class="scr scr--door">
<?= $view->render('partials/door', ['kicker' => 'Free Country', 'heading' => 'Terms']) ?>
  <div class="scr__day prose">
  <p>Free Country is in development. Sign-up is by invite only while we build it. These are short terms for that time. Full terms will be posted here before sign-up opens to everyone.</p>
  <h2>The basics</h2>
  <ul>
    <li>You must be 13 or older to play.</li>
    <li>The game is free. It's a work in progress, so things will break and change.</li>
    <li>We may reset game progress while we build. We'll say so first when we can.</li>
    <li>Keep your password to yourself. You're responsible for what happens on your account.</li>
    <li>Play fair and be decent to other players. We can change a name or close an account that breaks these rules.</li>
  </ul>
  <h2>Questions</h2>
  <p>Write to <a href="mailto:support@freecountrygame.com">support@freecountrygame.com</a>.</p>
  <p>Free Country is a game by Phoenix 2:33 LLC.</p>
  </div>
</article>
