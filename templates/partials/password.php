<?php

declare(strict_types=1);

/**
 * A password input with a "Show" button. The button appears only when JavaScript runs
 * (public/assets/js/app.js); without it, the field still works. Pasting is always allowed.
 *
 * @var \FreeCountry\View\View $view
 * @var string $id
 * @var string $label
 * @var string $autocomplete "current-password" or "new-password".
 * @var string|null $help Optional.
 * @var string|null $error Optional.
 */

$help = $help ?? '';
$error = $error ?? null;
$describedBy = trim(($help !== '' ? $id . '-help ' : '') . ($error !== null ? $id . '-error' : ''));
?>
<div class="field">
  <label class="label" for="<?= e($id) ?>"><?= e($label) ?></label>
<?php if ($help !== ''): ?>
  <p class="field__help" id="<?= e($id) ?>-help"><?= e($help) ?></p>
<?php endif ?>
<?php if ($error !== null): ?>
  <p class="field__error" id="<?= e($id) ?>-error"><span aria-hidden="true">&#9888;</span> <?= e($error) ?></p>
<?php endif ?>
  <div class="reveal">
    <input class="input reveal__input" id="<?= e($id) ?>" name="password" type="password" autocomplete="<?= e($autocomplete) ?>" autocapitalize="none" spellcheck="false"<?php if ($describedBy !== ''): ?> aria-describedby="<?= e($describedBy) ?>"<?php endif ?><?php if ($error !== null): ?> aria-invalid="true"<?php endif ?>>
    <button class="reveal__button" type="button" data-reveal="<?= e($id) ?>" aria-controls="<?= e($id) ?>" aria-pressed="false" hidden>Show</button>
  </div>
</div>
