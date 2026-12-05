<?php

declare(strict_types=1);

/**
 * The way to the safehouse board, on the town screen under Stash all: the board's name and how many
 * of the day's jobs are done.
 *
 * @var \FreeCountry\View\View $view
 * @var string $name The board's name, from the content.
 * @var int $done How many of the day's jobs are done.
 * @var int $jobs How many jobs the day's board holds.
 */
?>
<p class="board-link"><a class="btn" href="/safehouse#board"><span class="btn__label"><span><?= e($name) ?></span><span class="btn__note"><?= e(sprintf('%d of %d jobs done today', $done, $jobs)) ?></span></span></a></p>
