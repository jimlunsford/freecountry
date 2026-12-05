<?php

declare(strict_types=1);

/**
 * The safehouse board: the board's line, then the day's jobs, each with its count filled in, its
 * progress, what it pays and a done mark. The mark is a word in a box, so color is never the only
 * signal.
 *
 * @var \FreeCountry\View\View $view
 * @var string $name The board's name, from the content.
 * @var string $line The board's line for the game day.
 * @var list<array{line: string, progress: int, count: int, pay: int, done: bool}> $jobs
 * @var string $reset The next daily reset, like "0400 EST".
 */

$done = count(array_filter($jobs, static fn (array $job): bool => $job['done']));
?>
<section class="panel board" id="board" aria-labelledby="board-title">
  <div class="panel__head">
    <h2 class="label" id="board-title"><?= e($name) ?></h2>
  </div>
  <div class="panel__body">
    <p><?= e($line) ?></p>
    <ol class="board__jobs">
<?php foreach ($jobs as $job): ?>
      <li class="job">
        <p class="job__line"><?= e($job['line']) ?></p>
        <p class="job__meta">
          <span><?= e(sprintf('%d of %d', $job['progress'], $job['count'])) ?></span>
          <span><?= e(sprintf('Pays %d supplies', $job['pay'])) ?></span>
<?php if ($job['done']): ?>
          <span class="badge badge--player">Done</span>
<?php endif ?>
        </p>
      </li>
<?php endforeach ?>
    </ol>
    <p class="board__note"><?= e(sprintf('%d of %d done today. New jobs at %s.', $done, count($jobs), $reset)) ?></p>
  </div>
</section>
