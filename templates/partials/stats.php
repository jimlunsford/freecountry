<?php

declare(strict_types=1);

/**
 * A row of readout boxes, each a label and a value. One or two share a row of two, so no box sits
 * empty, and three fill a row of three. Values carry a sign or a word, so color is never the only
 * signal.
 *
 * @var \FreeCountry\View\View $view
 * @var list<array{label: string, value: string, class: string}> $stats
 */

$count = count($stats);
?>
<dl class="<?= e($count === 3 ? 'stats result__stats' : 'stats stats--two result__stats') ?>">
<?php foreach ($stats as $stat): ?>
  <div class="<?= e($count === 1 ? 'stat stat--wide' : 'stat') ?>"><dt class="label"><?= e($stat['label']) ?></dt><dd class="<?= e($stat['class']) ?>"><?= e($stat['value']) ?></dd></div>
<?php endforeach ?>
</dl>
