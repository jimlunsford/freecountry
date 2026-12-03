<?php

declare(strict_types=1);

/**
 * A notice box. Each starts with a word, so color is never the only signal.
 *
 * @var \FreeCountry\View\View $view
 * @var string $kind "done", "info" or "alert" (see FreeCountry\Support\Flash).
 * @var string $text
 */

[$tag, $class, $role] = match ($kind) {
    'done' => ['Done', 'notice notice--player', 'status'],
    'alert' => ['Alert', 'notice notice--threat', 'alert'],
    default => ['Note', 'notice', 'status'],
};
?>
<div class="<?= e($class) ?>" role="<?= e($role) ?>">
  <span class="notice__tag"><?= e($tag) ?></span>
  <p><?= e($text) ?></p>
</div>
