<?php

declare(strict_types=1);

/**
 * The front page: the poster, three beats on how the game plays, a radio intercept from the
 * content folder, and a second way in.
 *
 * @var \FreeCountry\View\View $view
 * @var array{id: string, title: string, paragraphs: list<string>} $intercept
 */

$beats = [
    ['Patrol every day.', 'One turn a day. Pick your risk, head out, bring back what you can carry.'],
    ['Free your town.', 'Columbus is held. Fight from the streets to the airport to City Hall.'],
    ['Fight with the resistance.', 'Report to the safehouse. Nobody frees a town alone.'],
];
?>
<div class="scr scr--door scr--landing">
  <section class="door__first">
    <figure class="feed door__pic"><?= $view->art('poster-landing', 'Columbus at night under occupation. A drone hangs over the courthouse and searchlights sweep the sky.', 'feed__art') ?></figure>
    <div class="door__name shell">
      <h1 class="poster__title">Free Country</h1>
      <p class="poster__line">They took Columbus. Take it back.</p>
      <div class="scr__go">
        <a class="btn btn--primary scr__lead" href="/enlist">Enlist</a>
        <a class="btn" href="/login">Log in</a>
      </div>
    </div>
  </section>
  <div class="door__more shell">
    <section class="beats" aria-label="How it plays">
<?php foreach ($beats as $index => [$heading, $line]): ?>
      <article class="beat">
        <h2 class="beat__title"><?= e($heading) ?></h2>
        <p class="beat__index label" aria-hidden="true"><?= e(sprintf('%02d', $index + 1)) ?></p>
        <p class="beat__line"><?= e($line) ?></p>
      </article>
<?php endforeach ?>
    </section>
    <section class="intercept" aria-label="Radio intercept">
      <p class="intercept__head"><span class="intercept__dot" aria-hidden="true"></span><?= e($intercept['title']) ?></p>
<?php foreach ($intercept['paragraphs'] as $paragraph): ?>
      <p class="intercept__line"><?= e($paragraph) ?></p>
<?php endforeach ?>
    </section>
    <div class="landing__cta">
      <a class="btn btn--primary" href="/enlist">Enlist</a>
      <p class="field__help">Invite-only while we build it.</p>
    </div>
  </div>
</div>
