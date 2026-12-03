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
<?php if ($view->isDevelopment()): ?>
  <meta name="robots" content="noindex, nofollow">
<?php endif ?>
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
  <div class="page shell">
    <main class="main" id="main">
<?= $contentHtml ?>
    </main>
<?php if (!$hasTabbar): ?>
    <footer class="site-footer">
      <p>A <a href="https://phoenix233.com">Phoenix 2:33 LLC</a> game by <a href="https://jimlunsford.com">Jim Lunsford</a>.</p>
      <p>&copy; <?= e($view->clock()->now()->format('Y')) ?> Phoenix 2:33 LLC. All rights reserved.</p>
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
