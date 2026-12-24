<?php

declare(strict_types=1);

/**
 * One button: a link, a form that posts, or a button that's off and says why.
 *
 * @var array{label: string, href?: string, post?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string} $b
 * @var string $class
 * @var string $index
 */

$note = $b['note'] ?? '';
$innerHtml = ($index === '' ? '' : '<span class="btn__index" aria-hidden="true">' . e($index) . '</span>')
    . '<span class="btn__label"><span>' . e($b['label']) . '</span>' . ($note === '' ? '' : '<span class="btn__note">' . e($note) . '</span>') . '</span>';
$class = 'btn ' . $class . (($b['primary'] ?? false) ? ' btn--primary' : '');
?>
<?php if (isset($b['href'])): ?>
<a class="<?= e($class) ?>" href="<?= e($b['href']) ?>"><?= $innerHtml ?></a>
<?php elseif ($b['disabled'] ?? false): ?>
<button class="<?= e($class) ?>" type="button" aria-disabled="true"><?= $innerHtml ?></button>
<?php else: ?>
<form method="post" action="<?= e($b['post'] ?? '') ?>"><?= $view->csrfField() ?><?php foreach ($b['fields'] ?? [] as $name => $value): ?><input type="hidden" name="<?= e($name) ?>" value="<?= e($value) ?>"><?php endforeach ?><button class="<?= e($class) ?>" type="submit"><?= $innerHtml ?></button></form>
<?php endif ?>
