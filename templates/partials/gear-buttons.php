<?php

declare(strict_types=1);

/**
 * The buttons under a gear item, or in a panel like Harlan's on the town: links, forms that post
 * with the CSRF token, or buttons that do nothing now and say why in their note. Smaller than a
 * scene's actions, but still a full tap target, and with no index numbers.
 *
 * @var \FreeCountry\View\View $view
 * @var list<array{label: string, href?: string, post?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}> $buttons
 */
?>
<div class="gear-buttons">
<?php foreach ($buttons as $button): ?>
<?php
    $class = 'btn btn--compact' . (($button['primary'] ?? false) ? ' btn--primary' : '');
    $note = $button['note'] ?? '';
    $labelHtml = '<span class="btn__label"><span>' . e($button['label']) . '</span>'
        . ($note === '' ? '' : '<span class="btn__note">' . e($note) . '</span>')
        . '</span>';
?>
<?php if (isset($button['href'])): ?>
  <a class="<?= e($class) ?>" href="<?= e($button['href']) ?>"><?= $labelHtml ?></a>
<?php elseif (isset($button['post'])): ?>
  <form method="post" action="<?= e($button['post']) ?>">
    <?= $view->csrfField() ?>
<?php foreach ($button['fields'] ?? [] as $fieldName => $fieldValue): ?>
    <input type="hidden" name="<?= e($fieldName) ?>" value="<?= e($fieldValue) ?>">
<?php endforeach ?>
    <button class="<?= e($class) ?>" type="submit"><?= $labelHtml ?></button>
  </form>
<?php elseif ($button['disabled'] ?? false): ?>
  <button class="<?= e($class) ?>" type="button" aria-disabled="true"><?= $labelHtml ?></button>
<?php else: ?>
<?php throw new InvalidArgumentException(sprintf('Button "%s" needs href, post or disabled.', $button['label'])); ?>
<?php endif ?>
<?php endforeach ?>
</div>
