<?php

declare(strict_types=1);

/**
 * The big buttons at the bottom of a scene, numbered 01 to 04.
 *
 * Each action is one of three kinds:
 *   ['label' => 'Head out', 'href' => '/patrol']             a link
 *   ['label' => 'Rest', 'post' => '/rest']                   a form that posts, with the CSRF token
 *   ['label' => 'Map', 'disabled' => true, 'note' => 'Soon'] a button that does nothing yet
 *
 * Options for every kind: 'primary' => true for the main action (one per scene),
 * and 'note' for a short second line. A post action can also send one field with
 * 'name' and 'value', such as the choice a player picked, or several with
 * 'fields' => ['name' => 'value'].
 *
 * Scenes show two to four actions. An error page may show one.
 *
 * @var \FreeCountry\View\View $view
 * @var list<array{label: string, href?: string, post?: string, name?: string, value?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}> $actions
 */

$count = count($actions);
if ($count < 1 || $count > 4) {
    throw new InvalidArgumentException(sprintf('A scene shows one to four actions, not %d.', $count));
}
?>
<div class="scene__actions">
<?php foreach ($actions as $index => $action): ?>
<?php
    $class = 'btn' . (($action['primary'] ?? false) ? ' btn--primary' : '');
    $number = sprintf('%02d', $index + 1);
    $note = $action['note'] ?? '';
    $labelHtml = '<span class="btn__index" aria-hidden="true">' . e($number) . '</span>'
        . '<span class="btn__label"><span>' . e($action['label']) . '</span>'
        . ($note === '' ? '' : '<span class="btn__note">' . e($note) . '</span>')
        . '</span>';
?>
<?php if (isset($action['href'])): ?>
  <a class="<?= e($class) ?>" href="<?= e($action['href']) ?>"><?= $labelHtml ?></a>
<?php elseif (isset($action['post'])): ?>
  <form method="post" action="<?= e($action['post']) ?>">
    <?= $view->csrfField() ?>
<?php if (isset($action['name'], $action['value'])): ?>
    <input type="hidden" name="<?= e($action['name']) ?>" value="<?= e($action['value']) ?>">
<?php endif ?>
<?php foreach ($action['fields'] ?? [] as $fieldName => $fieldValue): ?>
    <input type="hidden" name="<?= e($fieldName) ?>" value="<?= e($fieldValue) ?>">
<?php endforeach ?>
    <button class="<?= e($class) ?>" type="submit"><?= $labelHtml ?></button>
  </form>
<?php elseif ($action['disabled'] ?? false): ?>
  <button class="<?= e($class) ?>" type="button" aria-disabled="true"><?= $labelHtml ?></button>
<?php else: ?>
<?php throw new InvalidArgumentException(sprintf('Action "%s" needs href, post or disabled.', $action['label'])); ?>
<?php endif ?>
<?php endforeach ?>
</div>
