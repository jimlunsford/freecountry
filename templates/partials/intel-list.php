<?php

declare(strict_types=1);

/**
 * Every intel line the player has found, in the order they found them.
 *
 * @var list<string> $intel
 */
?>
<section class="panel intel" aria-labelledby="intel-list-title">
  <div class="panel__head">
    <h2 class="label" id="intel-list-title">Intel</h2>
  </div>
  <div class="panel__body">
<?php if ($intel === []): ?>
    <p>No intel yet. Story events on patrol leave it.</p>
<?php else: ?>
    <ol class="intel__list">
<?php foreach ($intel as $line): ?>
      <li><?= e($line) ?></li>
<?php endforeach ?>
    </ol>
<?php endif ?>
  </div>
</section>
