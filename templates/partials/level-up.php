<?php

declare(strict_types=1);

/**
 * The level-up banner on a win's result screen: the new level, one line from the content, and
 * what the level added, each a number with its sign. A win that crossed two marks shows one
 * banner, with the higher level.
 *
 * @var \FreeCountry\View\View $view
 * @var int $level The new level.
 * @var string $line One of the content's level-up lines.
 * @var \FreeCountry\Game\Growth $growth What the levels added: full health, Attack and Defense.
 */
?>
<section class="level-up" aria-labelledby="level-up-title">
  <div class="level-up__head"><h2 class="level-up__title" id="level-up-title">Level <?= e($level) ?></h2> <p class="level-up__tag">Level up</p></div>
  <p class="level-up__line"><?= e($line) ?></p>
<?= $view->render('partials/sums', ['stats' => [
    ['label' => 'Health', 'value' => sprintf('%+d', $growth->health), 'class' => 'readout text-player'],
    ['label' => 'Attack', 'value' => sprintf('%+d', $growth->attack), 'class' => 'readout'],
    ['label' => 'Defense', 'value' => sprintf('%+d', $growth->defense), 'class' => 'readout'],
]]) ?>
</section>
