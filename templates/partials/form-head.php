<?php

declare(strict_types=1);

/**
 * The top of a form page: a short label, the heading and any one-time notice.
 *
 * @var \FreeCountry\View\View $view
 * @var string $kicker
 * @var string $heading
 * @var array{kind: string, text: string}|null $flash Optional.
 */

$flash = $flash ?? null;
?>
<header class="form-page__head">
  <p class="label"><?= e($kicker) ?></p>
  <h1 class="scene__title"><?= e($heading) ?></h1>
</header>
<?php if ($flash !== null): ?>
<?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
