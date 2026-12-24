<?php

declare(strict_types=1);

/**
 * The second winds the player holds, in the safehouse: how many, what gives the next, and the item's card.
 *
 * @var \FreeCountry\View\View $view
 * @var string $name The second wind's name, from the content.
 * @var string $card Its card line, from the content.
 * @var int $held How many the player holds.
 * @var int $most The most a player can hold.
 * @var int $fullBoards Full-board days so far.
 * @var int $every Every this many full-board days gives one.
 */

$toNext = $every - $fullBoards % $every;
?>
<section class="panel second-wind" id="second-wind" aria-labelledby="second-winds-title">
  <div class="panel__head">
    <h2 class="label" id="second-winds-title"><?= e($name) ?></h2>
  </div>
  <?= $view->render('partials/sums', ['stats' => [
      ['label' => 'Held', 'value' => sprintf('%d of %d', $held, $most), 'class' => 'readout'],
      ['label' => 'Full boards', 'value' => (string) $fullBoards, 'class' => 'readout'],
  ]]) ?>
  <div class="panel__body">
    <p class="board__note"><?= e(sprintf('Every %d full boards give one. %d more to the next.', $every, $toNext)) ?></p>
    <p><?= e($card) ?></p>
  </div>
</section>
