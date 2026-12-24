<?php

declare(strict_types=1);

/**
 * What the game stores and why. Full policy comes before public sign-up.
 *
 * @var \FreeCountry\View\View $view
 */
?>
<article class="scr scr--door">
<?= $view->render('partials/door', ['kicker' => 'Free Country', 'heading' => 'Privacy']) ?>
  <div class="scr__day prose">
  <p>Free Country is in development and open by invite only. This is a short privacy note for that time. A full policy will be posted here before sign-up opens to everyone.</p>
  <h2>What we store</h2>
  <ul>
    <li>Your email address, to log you in and send account emails.</li>
    <li>Your player name, which other players see.</li>
    <li>Your birth month and year, to check you're 13 or older. Never the day.</li>
    <li>Your background, the one you picked at sign-up.</li>
    <li>When you log in and the IP address you log in from, to keep accounts secure.</li>
  </ul>
  <p>Your password is stored only as a one-way hash, which can't be turned back into the password.</p>
  <p>If you give an age under 13, sign-up stops and we keep nothing you typed. A cookie with nothing personal in it keeps that browser from signing up for 30 days.</p>
  <h2>Who else sees it</h2>
  <p>Account emails go out through Brevo, an email service. Brevo gets your email address and the message. Brevo also adds a hidden image to each email and sends its links through Brevo first, so it can count when an email is opened and when a link in it is tapped.</p>
  <p>When you pick a password, we check it against Pwned Passwords, a list of passwords seen in data breaches. Only the first 5 characters of a hash of the password leave our server. The password itself never does.</p>
  <p>No ads, and no trackers on the game's pages. We don't sell or share your information.</p>
  <h2>Cookies</h2>
  <p>We use a cookie to keep you logged in while you play, and another if you choose to stay logged in for 30 days. The only other one is the sign-up stop described above.</p>
  <h2>Your account</h2>
  <p>To see what we hold about you, or to delete your account, write to <a href="mailto:support@freecountrygame.com">support@freecountrygame.com</a>.</p>
  </div>
</article>
