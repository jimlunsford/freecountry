<?php

declare(strict_types=1);

/**
 * The style guide: every interface component on one page.
 *
 * Development only. config/routes.php registers /styleguide only when app.env is
 * "development", so in production this page does not exist.
 *
 * Text here is interface samples. Story text always comes from content-sample/, never from
 * the private content, so this page never shows real writing.
 *
 * @var \FreeCountry\View\View $view
 * @var list<array{token: string, hex: string, role: string}> $colors
 * @var list<array{fg: string, bg: string, fgHex: string, bgHex: string, use: string, ratio: string, passes: bool}> $textPairs
 * @var list<array{fg: string, bg: string, fgHex: string, bgHex: string, use: string, ratio: string, passes: bool}> $nonTextPairs
 * @var float $textMinimum
 * @var float $nonTextMinimum
 * @var array{id: string, title: string, paragraphs: list<string>} $story
 * @var array{id: string, title: string, text: list<string>, choices: list<array{id: string, label: string, text: list<string>, sometimes: list<string>}>} $event
 * @var array{id: string, speaker: string, lines: array<string, list<string>>} $dialogue
 * @var array{id: string, speaker: string, lines: array<string, list<string>>} $harlan
 * @var \FreeCountry\Game\PlayerState $sampleState
 * @var \FreeCountry\Game\PlayerState $topState A made-up player at the top level.
 * @var string $levelUpLine A sample level-up line.
 * @var \FreeCountry\Game\Growth $levelUpGrowth What level 4 adds.
 * @var \FreeCountry\View\GearText $gearText
 * @var \FreeCountry\Game\Gear\GearItem $gearSample A drop the sample player could wear.
 * @var \FreeCountry\Game\Gear\Inventory $fullPack A small full pack, for the drop panel's full-pack sample.
 * @var \FreeCountry\Game\Gear\GearItem|null $bossGearSample The first piece of boss gear, or null.
 * @var array{
 *     board: array{name: string, line: string, jobs: list<array{line: string, progress: int, count: int, pay: int, done: bool}>, reset: string},
 *     news: array{name: string, jobs: list<array{line: string, done: string, pay: int}>, pay: int, wind: string|null}|null,
 *     link: array{name: string, done: int, jobs: int},
 *     wind: array{name: string, held: int, most: int, line: string|null, health: int, day: string, back: string}|null,
 *     winds: array{name: string, card: string, held: int, most: int, fullBoards: int, every: int},
 * } $boardSamples The safehouse board and the second wind, for a made-up player.
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var string $feedTime
 * @var string $feedZone
 * @var bool $checkPassed
 * @var bool $testErrorButton
 */

use FreeCountry\Game\Patrol\DropStatus;

$sections = [
    'color' => 'Color',
    'contrast' => 'Contrast',
    'type' => 'Type',
    'buttons' => 'Buttons',
    'scene' => 'Scene card',
    'feed' => 'Feed',
    'bars' => 'Bars and stats',
    'log' => 'Combat log',
    'notices' => 'Notices and badges',
    'panels' => 'Panels and dialogue',
    'gear' => 'Gear',
    'forms' => 'Forms',
    'tabbar' => 'Tab bar',
    'art' => 'Art',
    'errors' => 'Error pages',
];

$clock = $feedTime . ' ' . $feedZone;

// The sample event's choices become the scene's actions, plus one that is not ready yet.
$choiceActions = [];
foreach (array_slice($event['choices'], 0, 3) as $index => $choice) {
    $choiceActions[] = ['label' => $choice['label'], 'href' => '#scene', 'primary' => $index === 0];
}
$choiceActions[] = ['label' => 'Use an item', 'disabled' => true, 'note' => 'Not yet available'];

$greeting = $dialogue['lines']['greeting'][0] ?? '';
?>
<header class="sg-head">
  <p class="label">Development only</p>
  <h1>Style guide</h1>
  <p>Every interface component in one place. This page does not exist when the app runs in production.</p>
</header>

<nav class="sg-toc" aria-label="Sections">
  <ul>
<?php foreach ($sections as $id => $name): ?>
    <li><a href="#<?= e($id) ?>"><?= e($name) ?></a></li>
<?php endforeach ?>
  </ul>
</nav>

<section class="sg-section" id="color" aria-labelledby="color-title">
  <h2 id="color-title">Color</h2>
  <p>Every color is a token in app.css. Each one has a single job.</p>
  <ul class="swatches">
<?php foreach ($colors as $color): ?>
    <li class="swatch">
      <span class="swatch__chip bg--<?= e($color['token']) ?>"></span>
      <code class="swatch__name">--<?= e($color['token']) ?></code>
      <span class="swatch__hex readout"><?= e($color['hex']) ?></span>
      <span class="swatch__role"><?= e($color['role']) ?></span>
    </li>
<?php endforeach ?>
  </ul>
</section>

<section class="sg-section" id="contrast" aria-labelledby="contrast-title">
  <h2 id="contrast-title">Contrast</h2>
  <p>WCAG AA. Text needs <?= e(number_format($textMinimum, 1)) ?>:1. Bars, borders and the focus ring need <?= e(number_format($nonTextMinimum, 1)) ?>:1. The test suite checks the same pairs, and docs/design.md lists them.</p>
  <h3>Text</h3>
  <ul class="pairs">
<?php foreach ($textPairs as $pair): ?>
    <li class="pair">
      <span class="pair__sample fg--<?= e($pair['fg']) ?> bg--<?= e($pair['bg']) ?>" aria-hidden="true">Aa</span>
      <span class="pair__info">
        <span><?= e($pair['use']) ?></span>
        <code class="pair__tokens"><?= e($pair['fg']) ?> on <?= e($pair['bg']) ?></code>
      </span>
      <span class="pair__result">
        <span class="readout"><?= e($pair['ratio']) ?>:1</span>
        <span class="badge badge--<?= e($pair['passes'] ? 'player' : 'threat') ?>"><?= e($pair['passes'] ? 'Pass' : 'Fail') ?></span>
      </span>
    </li>
<?php endforeach ?>
  </ul>
  <h3>Bars, borders and focus</h3>
  <ul class="pairs">
<?php foreach ($nonTextPairs as $pair): ?>
    <li class="pair">
      <span class="pair__sample bg--<?= e($pair['bg']) ?>" aria-hidden="true"><span class="pair__block bg--<?= e($pair['fg']) ?>"></span></span>
      <span class="pair__info">
        <span><?= e($pair['use']) ?></span>
        <code class="pair__tokens"><?= e($pair['fg']) ?> on <?= e($pair['bg']) ?></code>
      </span>
      <span class="pair__result">
        <span class="readout"><?= e($pair['ratio']) ?>:1</span>
        <span class="badge badge--<?= e($pair['passes'] ? 'player' : 'threat') ?>"><?= e($pair['passes'] ? 'Pass' : 'Fail') ?></span>
      </span>
    </li>
<?php endforeach ?>
  </ul>
</section>

<section class="sg-section" id="type" aria-labelledby="type-title">
  <h2 id="type-title">Type</h2>
  <p class="label">Barlow Condensed: headings, labels and buttons</p>
  <p class="display sg-specimen">Free Country 0123456789</p>
  <h3>A third-level heading</h3>
  <p class="label">Barlow: story text</p>
  <p class="text-muted">Story text is 1.125rem: 18px at the default text size. It grows with the phone's text settings and is never below 16px.</p>
  <div class="story">
<?php foreach ($story['paragraphs'] as $paragraph): ?>
    <p><?= e($paragraph) ?></p>
<?php endforeach ?>
  </div>
  <p class="label">JetBrains Mono: numbers, timestamps and the combat log</p>
  <p class="readout sg-specimen"><?= e($clock) ?> 007/100 +12</p>
  <p>Body text is 16px, with a <a href="#type">link</a>.</p>
  <p class="text-muted">Muted text for captions and help.</p>
</section>

<section class="sg-section" id="buttons" aria-labelledby="buttons-title">
  <h2 id="buttons-title">Buttons</h2>
  <p>Big, square and numbered. Each is at least 44px tall. They press in the moment a finger lands.</p>
  <?= $view->render('partials/actions', ['actions' => [
      ['label' => 'Main action', 'href' => '#buttons', 'primary' => true],
      ['label' => 'Second action', 'href' => '#buttons'],
      ['label' => 'With a note', 'href' => '#buttons', 'note' => 'A short second line'],
      ['label' => 'Not yet', 'disabled' => true, 'note' => 'Opens soon'],
  ]]) ?>
</section>

<section class="sg-section" id="scene" aria-labelledby="scene-title">
  <h2 id="scene-title">Scene card</h2>
  <p>The base of every game screen: art on the feed, story text, then two to four actions where the thumb lands. This one uses the sample event.</p>
  <div class="sg-frame">
    <?= $view->scene([
        'headingLevel' => 3,
        'kicker' => 'Patrol',
        'heading' => $event['title'],
        'art' => 'scene-patrol',
        'artAlt' => 'A county road at night. Power lines run to the horizon.',
        'hud' => ['Live', 'Cam 02', 'County Rd', $clock],
        'live' => true,
        'paragraphs' => $event['text'],
        'actions' => $choiceActions,
    ]) ?>
  </div>
</section>

<section class="sg-section" id="feed" aria-labelledby="feed-title">
  <h2 id="feed-title">Feed</h2>
  <p>Art fills a 16:9 frame with scanlines, corner brackets and a reticle on top. It flickers once as it loads. Players who ask for reduced motion see no flicker.</p>
  <p class="label">With HUD chips</p>
  <?= $view->render('partials/feed', ['art' => 'scene-town', 'alt' => 'A small town at dusk.', 'hud' => ['Live', 'Feed 01', 'Columbus IN', $clock], 'live' => true, 'portrait' => false]) ?>
  <p class="label">Missing art</p>
  <?= $view->render('partials/feed', ['art' => 'missing', 'alt' => 'No signal.', 'hud' => [], 'live' => false, 'portrait' => false]) ?>
</section>

<section class="sg-section" id="bars" aria-labelledby="bars-title">
  <h2 id="bars-title">Bars and stats</h2>
  <p>Bars are rows of square segments with the exact value printed beside them, so color is never the only signal.</p>
  <div class="sg-stack">
    <?= $view->render('partials/meter', ['label' => 'Health', 'value' => 7, 'max' => 10, 'kind' => 'player']) ?>
    <?= $view->render('partials/meter', ['label' => 'Enemy', 'value' => 4, 'max' => 9, 'kind' => 'threat']) ?>
    <?= $view->render('partials/meter', ['label' => 'XP', 'value' => 30, 'max' => 100, 'kind' => 'neutral']) ?>
    <?= $view->render('partials/meter', ['label' => 'Loot', 'value' => 6, 'max' => 20, 'kind' => 'loot']) ?>
  </div>
  <p>One point left still lights one segment. Zero lights none.</p>
  <div class="sg-stack">
    <?= $view->render('partials/meter', ['label' => 'Health', 'value' => 1, 'max' => 100, 'kind' => 'player']) ?>
    <?= $view->render('partials/meter', ['label' => 'Health', 'value' => 0, 'max' => 10, 'kind' => 'player']) ?>
  </div>
  <dl class="stats">
    <div class="stat"><dt class="label">Level</dt><dd class="readout">01</dd></div>
    <div class="stat"><dt class="label">Day</dt><dd class="readout">001</dd></div>
    <div class="stat"><dt class="label">Patrols</dt><dd class="readout">18</dd></div>
  </dl>
  <p>The town's status strip: health, the level with its XP bar, patrols left, carried supplies and the time to the next 0400. The countdown is right without JavaScript; with it, it ticks.</p>
  <?= $view->render('partials/status', ['state' => $sampleState, 'resetTime' => $resetTime, 'resetZone' => $resetZone, 'secondsLeft' => $secondsLeft]) ?>
  <p>The level bar fills with the XP won toward the next level. At the top level it stays full and says so. XP keeps counting there.</p>
  <div class="sg-stack">
    <?= $view->render('partials/level', ['state' => $topState]) ?>
  </div>
  <p>The level-up banner, on a win's result screen: the new level, one line from the content and what the level added, each with its sign.</p>
  <?= $view->render('partials/level-up', ['level' => 4, 'line' => $levelUpLine, 'growth' => $levelUpGrowth]) ?>
</section>

<section class="sg-section" id="log" aria-labelledby="log-title">
  <h2 id="log-title">Combat log</h2>
  <p>Monospace, newest last. Every value has a sign and a unit as well as a color. A boss's warning is a whole line in the threat color, and it starts with the word "Warning:", so the color is never the only signal.</p>
  <ol class="log" aria-label="Sample combat log">
    <li class="log__line"><span class="log__time"><?= e($feedTime) ?></span>A sample enemy spots you.</li>
    <li class="log__line"><span class="log__time"><?= e($feedTime) ?></span>You hit the sample enemy. <span class="log__value is-damage">-4 HP</span></li>
    <li class="log__line is-warning"><span class="log__time"><?= e($feedTime) ?></span><span class="log__value is-warning">Warning:</span> A sample boss gets ready to strike.</li>
    <li class="log__line"><span class="log__time"><?= e($feedTime) ?></span>The sample enemy hits you. <span class="log__value is-damage">-3 HP</span></li>
    <li class="log__line"><span class="log__time"><?= e($feedTime) ?></span>You patch yourself up. <span class="log__value is-heal">+2 HP</span></li>
    <li class="log__line"><span class="log__time"><?= e($feedTime) ?></span>You find a sample item. <span class="log__value is-loot">+1 item</span></li>
  </ol>
</section>

<section class="sg-section" id="notices" aria-labelledby="notices-title">
  <h2 id="notices-title">Notices and badges</h2>
  <p>Every notice starts with a word, so the color is never the only signal.</p>
  <div class="notice notice--player"><span class="notice__tag">Done</span><p>A success message.</p></div>
  <div class="notice notice--threat"><span class="notice__tag">Alert</span><p>A warning about danger or a failed action.</p></div>
  <div class="notice notice--loot"><span class="notice__tag">Loot</span><p>A reward message.</p></div>
  <div class="notice"><span class="notice__tag">Note</span><p>A plain tip or status message.</p></div>
  <p class="sg-badges">
    <span class="badge badge--action">New</span>
    <span class="badge badge--threat">Hostile</span>
    <span class="badge badge--player">Ally</span>
    <span class="badge badge--loot">Rare</span>
    <span class="badge">Common</span>
  </p>
</section>

<section class="sg-section" id="panels" aria-labelledby="panels-title">
  <h2 id="panels-title">Panels and dialogue</h2>
  <div class="panel">
    <div class="panel__head"><p class="label">Panel</p><span class="badge">Tag</span></div>
    <div class="panel__body"><p>Panels group related things, like gear slots or a list of contacts.</p></div>
  </div>
  <div class="panel">
    <div class="panel__head"><p class="label"><?= e($dialogue['speaker']) ?></p></div>
    <div class="panel__body dialogue__body">
      <?= $view->art('portrait-placeholder', '', 'dialogue__portrait') ?>
      <div class="story"><p><?= e($greeting) ?></p></div>
    </div>
  </div>
  <p>A voice on the town screen: what it is, who speaks and the line for the game day.</p>
  <?= $view->render('partials/voice', [
      'id' => 'sg-voice-title',
      'headingLevel' => 3,
      'title' => 'Standing orders',
      'speaker' => $harlan['speaker'],
      'line' => $harlan['lines']['standing_orders'][0] ?? '',
      'art' => 'portrait-harlan',
  ]) ?>
</section>

<section class="sg-section" id="gear" aria-labelledby="gear-title">
  <h2 id="gear-title">Gear</h2>
  <p>A gear item: its name, badges for its slot, its level and a drop's side, its card line from the content and what it adds. On the swap screen it shows what wearing it would change, each change with its sign, and the button to wear it.</p>
  <div class="panel">
    <div class="panel__head"><p class="label">From your pack</p></div>
    <div class="panel__body gear-list">
      <?= $view->render('partials/gear-item', [
          'item' => $gearSample,
          'text' => $gearText,
          'headingLevel' => 3,
          'price' => '',
          'note' => '',
          'changes' => $gearText->changes($sampleState->stats, $gearSample),
          'buttons' => [
              ['label' => 'Wear it', 'href' => '#gear', 'primary' => true, 'note' => 'What you wear now goes in your pack'],
              ['label' => 'Leave', 'disabled' => true, 'note' => 'Fight in progress'],
          ],
      ]) ?>
    </div>
  </div>
<?php if ($bossGearSample !== null): ?>
  <p>Boss gear: its own art above its name, 16:9 like a scene, and a gold "Boss gear" badge. It can't be left behind or sold (decision 64), so its Leave is off.</p>
  <div class="panel">
    <div class="panel__head"><p class="label">Pack</p></div>
    <div class="panel__body gear-list">
      <?= $view->render('partials/gear-item', [
          'item' => $bossGearSample,
          'text' => $gearText,
          'headingLevel' => 3,
          'price' => '',
          'note' => '',
          'changes' => [],
          'buttons' => [
              ['label' => 'Wear', 'href' => '#gear'],
              ['label' => 'Leave', 'disabled' => true, 'note' => 'Boss gear stays'],
          ],
      ]) ?>
    </div>
  </div>
<?php endif ?>
  <p>A win's drop on the result screen, with a full pack: the panel says so and lists the pack, so the player can leave an item to make room. Wear it, Pack it and Leave it are the scene's actions.</p>
  <?= $view->render('partials/drop', [
      'item' => $gearSample,
      'status' => DropStatus::Waiting,
      'changes' => $gearText->changes($sampleState->stats, $gearSample),
      'packFull' => true,
      'inventory' => $fullPack,
      'text' => $gearText,
  ]) ?>
</section>

<section class="sg-section" id="sg-board" aria-labelledby="sg-board-title">
  <h2 id="sg-board-title">The board and the second wind</h2>
  <p>The safehouse board: the day's line, then the three jobs, each with its progress, what it pays and a Done mark once it's finished. A gold edge, as for loot.</p>
  <?= $view->render('partials/board', $boardSamples['board']) ?>
  <p>On the town, the way to the board, with how many of the day's jobs are done.</p>
  <?= $view->render('partials/board-link', $boardSamples['link']) ?>
<?php if ($boardSamples['news'] !== null): ?>
  <p>On the screen where a job finishes: the job, one of the done lines and its pay, then the second wind's line when a full board earned one.</p>
  <?= $view->render('partials/board-news', $boardSamples['news']) ?>
<?php endif ?>
<?php if ($boardSamples['wind'] !== null): ?>
  <p>The second wind, on the loss result, the aid station and the town while the player is out until 0400. Once one is used that day, the content's "already used" line takes the button's place. An olive edge, as for the player.</p>
  <?= $view->render('partials/second-wind', $boardSamples['wind']) ?>
<?php endif ?>
  <p>In the safehouse, under the board: the second winds held, and how many full boards to the next.</p>
  <?= $view->render('partials/second-winds-held', $boardSamples['winds']) ?>
</section>

<section class="sg-section" id="forms" aria-labelledby="forms-title">
  <h2 id="forms-title">Forms</h2>
  <p>Every form that posts carries a CSRF token. The app checks it before any page code runs.</p>
<?php if ($checkPassed): ?>
  <div class="notice notice--player" role="status"><span class="notice__tag">Done</span><p>The form token checked out.</p></div>
<?php endif ?>
  <form class="panel" method="post" action="/styleguide">
    <div class="panel__head"><p class="label">Sample form</p></div>
    <div class="panel__body">
      <?= $view->csrfField() ?>
      <div class="field">
        <label class="label" for="sg-callsign">Callsign</label>
        <input class="input" id="sg-callsign" name="callsign" type="text" autocomplete="off" aria-describedby="sg-callsign-help">
        <p class="field__help" id="sg-callsign-help">Help text sits under the field.</p>
      </div>
      <div class="field">
        <label class="label" for="sg-code">Invite code</label>
        <input class="input" id="sg-code" name="code" type="text" value="XXXX" aria-invalid="true" aria-describedby="sg-code-error">
        <p class="field__error" id="sg-code-error">Error: that code does not exist.</p>
      </div>
      <button class="btn btn--primary" type="submit"><span class="btn__label"><span>Send with the token</span></span></button>
    </div>
  </form>
  <form class="sg-plain-form" method="post" action="/styleguide">
    <button class="btn" type="submit"><span class="btn__label"><span>Send without a token</span><span class="btn__note">Shows the 403 page</span></span></button>
  </form>
</section>

<section class="sg-section" id="tabbar" aria-labelledby="tabbar-title">
  <h2 id="tabbar-title">Tab bar</h2>
  <p>Logged-in screens get the tab bar, pinned to the bottom of this page. Town is the active tab here. Map is not built yet, so it is not a link and says so.</p>
</section>

<section class="sg-section" id="art" aria-labelledby="art-title">
  <h2 id="art-title">Art</h2>
  <p>Every image loads by name from public/assets/art/. To swap art, drop in a file with the same name.</p>
  <ul class="sg-art">
<?php foreach ($view->artNames() as $name): ?>
    <li>
      <figure>
        <?= $view->art($name, '', 'sg-art__img') ?>
        <figcaption><?= e($name) ?></figcaption>
      </figure>
    </li>
<?php endforeach ?>
  </ul>
</section>

<section class="sg-section" id="errors" aria-labelledby="errors-title">
  <h2 id="errors-title">Error pages</h2>
  <p>Players see a short message and a reference code, never error details.</p>
  <p><a href="/styleguide/no-such-page">See the 404 page</a>. The "Send without a token" button above shows the 403 page.</p>
<?php if ($testErrorButton): ?>
  <p>This button breaks a request on purpose. The page shows only a reference code, and the details go to the log. It shows only while app.test_error_button is true in the config.</p>
  <form class="sg-plain-form" method="post" action="/styleguide/error">
    <?= $view->csrfField() ?>
    <button class="btn" type="submit"><span class="btn__label"><span>Force a test error</span><span class="btn__note">Shows the 500 page</span></span></button>
  </form>
<?php endif ?>
</section>
