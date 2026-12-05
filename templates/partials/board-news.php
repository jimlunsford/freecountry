<?php

declare(strict_types=1);

/**
 * What an action did on the safehouse board, on the screen where it happened: each job it finished
 * with one of the done lines and its pay, then the second wind's line when a full board gave one, or
 * would have. With no job, like a second wind from a boss, only the second wind's line.
 *
 * @var \FreeCountry\View\View $view
 * @var string $name The board's name, from the content, or the second wind's with no job.
 * @var list<array{line: string, done: string, pay: int}> $jobs
 * @var int $pay Supplies paid into carried supplies, every job together.
 * @var string|null $wind The second wind's line, or null.
 */
?>
<section class="panel board" aria-labelledby="board-news-title">
  <div class="panel__head">
    <h2 class="label" id="board-news-title"><?= e($name) ?></h2>
  </div>
  <div class="panel__body">
<?php if ($jobs !== []): ?>
    <ul class="board__jobs">
<?php foreach ($jobs as $job): ?>
      <li class="job">
        <p class="job__line"><?= e($job['line']) ?> <span class="badge badge--player">Done</span></p>
        <p><?= e($job['done']) ?></p>
        <p class="job__meta"><span class="text-loot"><?= e(sprintf('+%d supplies', $job['pay'])) ?></span></p>
      </li>
<?php endforeach ?>
    </ul>
<?php if (count($jobs) > 1): ?>
    <p class="board__note"><?= e(sprintf('+%d supplies in all, into what you carry.', $pay)) ?></p>
<?php else: ?>
    <p class="board__note">Paid into what you carry.</p>
<?php endif ?>
<?php endif ?>
<?php if ($wind !== null): ?>
    <p><?= e($wind) ?></p>
<?php endif ?>
  </div>
</section>
