<?php

declare(strict_types=1);

/**
 * Lines of a fight's log, each with its time and any numbers beside it: damage, health back,
 * supplies spent. Every number carries its sign and unit, so color is never the only signal. A
 * boss's warning is in the threat color, and starts with the word "Warning".
 *
 * @var \FreeCountry\View\View $view
 * @var string $label What the list holds, for screen readers.
 * @var list<array{time: string, round: int, text: string, values: list<array{text: string, kind: string}>, warning?: bool}> $rows
 */
?>
<ol class="log" aria-label="<?= e($label) ?>">
<?php foreach ($rows as $row): ?>
  <li class="<?= e(($row['warning'] ?? false) ? 'log__line is-warning' : 'log__line') ?>"><span class="log__time"><?= e($row['time']) ?></span><?php if ($row['warning'] ?? false): ?><span class="log__value is-warning">Warning:</span> <?php endif ?><?= e($row['text']) ?><?php foreach ($row['values'] as $value): ?> <span class="log__value is-<?= e($value['kind']) ?>"><?= e($value['text']) ?></span><?php endforeach ?></li>
<?php endforeach ?>
</ol>
