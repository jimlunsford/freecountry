<?php

declare(strict_types=1);

/**
 * The page shell around every screen.
 *
 * A page with an active tab is a logged-in screen and gets the bottom tab bar.
 * Every other page gets the site footer instead.
 *
 * @var \FreeCountry\View\View $view
 * @var string $pageTitle
 * @var string $contentHtml
 * @var string|null $activeTab
 * @var list<string> $styles Extra stylesheets under public/assets/, like "css/styleguide.css".
 * @var bool $fullBleed True lets the page run edge to edge, like the landing poster.
 * @var bool $ageNote False leaves "Ages 13 and up" out of the footer, on the sign-up step
 *                    that asks for a birthday, so that question stays neutral.
 */

$title = $pageTitle === 'Free Country' ? $pageTitle : $pageTitle . ' | Free Country';
$hasTabbar = $activeTab !== null;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="color-scheme" content="dark">
  <!-- Matches --color-bg in app.css. tests/Unit/Design/PaletteTest.php keeps them in step. -->
  <meta name="theme-color" content="#0e110c">
  <title><?= e($title) ?></title>
  <link rel="icon" href="<?= e($view->artUrl('icon-app')) ?>" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e($view->asset('css/app.css')) ?>">
<?php foreach ($styles as $style): ?>
  <link rel="stylesheet" href="<?= e($view->asset($style)) ?>">
<?php endforeach ?>
  <script src="<?= e($view->asset('js/app.js')) ?>" defer></script>
</head>
<body class="<?= e($hasTabbar ? 'has-tabbar' : 'no-tabbar') ?>">
  <a class="skip-link" href="#main">Skip to content</a>
  <div class="<?= e($fullBleed ? 'page page--full' : 'page shell') ?>">
    <main class="main" id="main">
<?= $contentHtml ?>
    </main>
<?php if (!$hasTabbar): ?>
    <footer class="<?= e($fullBleed ? 'site-footer shell' : 'site-footer') ?>">
      <ul class="footer-links">
        <li><a href="/terms">Terms</a></li>
        <li><a href="/privacy">Privacy</a></li>
        <li><a href="/about">About</a></li>
      </ul>
<?php if ($ageNote): ?>
      <p>Ages 13 and up. Free. Plays in your browser.</p>
<?php else: ?>
      <p>Free. Plays in your browser.</p>
<?php endif ?>
      <p>Copyright &copy; 2026 <a class="footer-owner" href="https://jimlunsford.com">Jim Lunsford</a>. All rights reserved.</p>
      <p>A <a class="footer-owner" href="https://phoenix233.com">Phoenix 2:33 LLC</a> Project.</p>
<?php if ($view->isDevelopment()): ?>
      <p>Development mode. <a href="/styleguide">Style guide</a></p>
<?php endif ?>
    </footer>
<?php endif ?>
  </div>
<?php if ($activeTab !== null): ?>
  <?= $view->render('partials/tabbar', ['activeTab' => $activeTab]) ?>
<?php endif ?>
</body>
</html>
