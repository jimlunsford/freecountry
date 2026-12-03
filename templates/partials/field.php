<?php

declare(strict_types=1);

/**
 * One labeled text input, with optional help text and error message.
 *
 * @var \FreeCountry\View\View $view
 * @var string $id
 * @var string $name
 * @var string $label
 * @var string $type "text" or "email".
 * @var string $value
 * @var string $autocomplete
 * @var string|null $help Optional.
 * @var string|null $error Optional.
 * @var array<string, string>|null $attrs Optional extra attributes, like ['inputmode' => 'email'].
 */

$help = $help ?? '';
$error = $error ?? null;
$attrs = $attrs ?? [];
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
  <input class="input" id="<?= e($id) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>" autocomplete="<?= e($autocomplete) ?>"<?php if ($describedBy !== ''): ?> aria-describedby="<?= e($describedBy) ?>"<?php endif ?><?php if ($error !== null): ?> aria-invalid="true"<?php endif ?><?php foreach ($attrs as $attr => $attrValue): ?> <?= e($attr) ?>="<?= e($attrValue) ?>"<?php endforeach ?>>
</div>
