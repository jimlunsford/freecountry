<?php

declare(strict_types=1);

/**
 * Lines of a fight's log, each with its time and any numbers beside it: damage, health back,
 * supplies spent. Every number carries its sign and unit, so color is never the only signal.
 *
 * @var \FreeCountry\View\View $view
 * @var string $label What the list holds, for screen readers.
 * @var list<array{time: string, round: int, text: string, values: list<array{text: string, kind: string}>}> $rows
 */
?>
<ol class="log" aria-label="<?= e($label) ?>">
<?php foreach ($rows as $row): ?>
  <li class="log__line"><span class="log__time"><?= e($row['time']) ?></span><?= e($row['text']) ?><?php foreach ($row['values'] as $value): ?> <span class="log__value is-<?= e($value['kind']) ?>"><?= e($value['text']) ?></span><?php endforeach ?></li>
<?php endforeach ?>
</ol>
