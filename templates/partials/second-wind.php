<?php

declare(strict_types=1);

/**
 * The second wind, on a screen the player sees while out until 0400 after a loss: the button that
 * uses one, or the "already used today" line. The form carries the game day and the second winds
 * the page showed, so a double tap uses one once.
 *
 * @var \FreeCountry\View\View $view
 * @var string $name The second wind's name, from the content.
 * @var int $held How many the player holds.
 * @var int $most The most a player can hold.
 * @var string|null $line The "already used today" line, or null when the player can use one.
 * @var int $health The health it puts the player back on their feet with.
 * @var string $day The game day the page shows.
 * @var string $back Where the form sends the player back to: "town" or "aid-station".
 */
?>
<section class="panel second-wind" aria-labelledby="second-wind-title">
  <div class="panel__head">
    <h2 class="label" id="second-wind-title"><?= e($name) ?></h2>
  </div>
  <div class="panel__body">
<?php if ($line !== null): ?>
    <p><?= e($line) ?></p>
<?php else: ?>
    <p><?= e(sprintf('You hold %d of %d. One a day.', $held, $most)) ?></p>
    <form method="post" action="/second-wind">
      <?= $view->csrfField() ?>
      <input type="hidden" name="day" value="<?= e($day) ?>">
      <input type="hidden" name="held" value="<?= e($held) ?>">
      <input type="hidden" name="back" value="<?= e($back) ?>">
      <button class="btn" type="submit"><span class="btn__label"><span>Use one</span><span class="btn__note"><?= e(sprintf('Back on your feet at %d health', $health)) ?></span></span></button>
    </form>
<?php endif ?>
  </div>
</section>
