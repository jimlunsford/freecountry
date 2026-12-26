<?php

declare(strict_types=1);

/**
 * Rows in the garage for what needs a higher level: the item's name, the level it needs, what it
 * adds and its price. There is nothing to press.
 *
 * @var \FreeCountry\View\View $view
 * @var list<array{name: string, level: int, adds: string, price: string}> $rows
 */
?>
<ul class="wares">
<?php foreach ($rows as $row): ?>
  <li class="ware"><span class="ware__name"><?= e($row['name']) ?></span> <span class="ware__do badge"><?= e(sprintf('Level %d', $row['level'])) ?></span> <span class="ware__adds readout"><?= e($row['adds']) ?></span> <span class="ware__price"><?= e($row['price']) ?></span></li>
<?php endforeach ?>
</ul>
