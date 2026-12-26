<?php

declare(strict_types=1);

/**
 * What it gave and what it took: the number, then what it is under it.
 *
 * @var list<array{label: string, value: string, class: string}> $stats
 */
?>
<dl class="sums">
<?php foreach ($stats as $stat): ?>
  <div class="sums__one"><dt class="haul__what"><?= e($stat['label']) ?></dt><dd class="<?= e($stat['class']) ?>"><?= e($stat['value']) ?></dd></div>
<?php endforeach ?>
</dl>
