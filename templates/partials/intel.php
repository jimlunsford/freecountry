<?php

declare(strict_types=1);

/**
 * The intel line that ends every result of a story event, whatever the choice. The player keeps
 * it: Harlan's corner in the safehouse lists every intel line they have found, in order.
 *
 * @var \FreeCountry\View\View $view
 * @var string $line
 */
?>
<section class="panel intel" aria-labelledby="intel-title">
  <div class="panel__head">
    <h2 class="label" id="intel-title">Intel</h2>
  </div>
  <div class="panel__body">
    <p><?= e($line) ?></p>
  </div>
</section>
