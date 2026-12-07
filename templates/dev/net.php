<?php

declare(strict_types=1);

/**
 * The radio net's dev tools. Development only and admins only: in production this page doesn't
 * exist. Every use is logged.
 *
 * @var \FreeCountry\View\View $view
 * @var array{kind: string, text: string}|null $flash
 * @var array<int, string> $players Every player's name by id, in name order.
 * @var int $adminId The admin using the tools, picked first.
 * @var list<string> $kinds The kinds of event post, by id.
 * @var int $total Posts and replies on the net now.
 * @var int $mostFill
 * @var int $wait The seconds between posts.
 * @var int $perDay Posts and replies a game day.
 */

$pick = static fn (string $id): array => ['id' => $id, 'players' => $players, 'adminId' => $adminId];
?>
<section class="form-page">
<?= $view->render('partials/form-head', ['kicker' => 'Development only', 'heading' => 'Radio net tools', 'flash' => $flash]) ?>
  <div class="story">
    <p>For testing the radio net on the dev site. Only admins see this page, it doesn't exist in production, and every use is logged. The net holds <?= e($total) ?> posts and replies now.</p>
  </div>

  <div class="dev-tools">
    <form class="panel" method="post" action="/dev/net" aria-labelledby="net-send-title">
      <div class="panel__head"><h2 class="label" id="net-send-title">Post or reply as a player</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="send">
        <div class="field">
          <label class="label" for="net-send-player">Player</label>
          <?= $view->render('dev/player-select', $pick('net-send-player')) ?>
        </div>
        <div class="field">
          <label class="label" for="net-send-parent">Reply under post</label>
          <input class="input" id="net-send-parent" name="parent" inputmode="numeric" autocomplete="off">
          <span class="field__help">A post's id, from its address: /net/post/12 is 12. Leave it empty to post.</span>
        </div>
        <div class="field">
          <label class="label" for="net-send-text">Text</label>
          <textarea class="input write__text" id="net-send-text" name="text" rows="3" required></textarea>
          <span class="field__help">Skips the first briefing and the limits. The length and the filters still apply.</span>
        </div>
        <button class="btn" type="submit">Send as this player</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/net" aria-labelledby="net-event-title">
      <div class="panel__head"><h2 class="label" id="net-event-title">Make an event post</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="event">
        <div class="field">
          <label class="label" for="net-event-player">Player</label>
          <?= $view->render('dev/player-select', $pick('net-event-player')) ?>
        </div>
        <div class="field">
          <label class="label" for="net-event-kind">Kind</label>
          <select class="input" id="net-event-kind" name="kind" required>
<?php foreach ($kinds as $kind): ?>
            <option value="<?= e($kind) ?>"><?= e($kind) ?></option>
<?php endforeach ?>
          </select>
          <span class="field__help">A level-up shows the player's level now. Posts even with their event posts off.</span>
        </div>
        <button class="btn" type="submit">Make the event post</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/net" aria-labelledby="net-limits-title">
      <div class="panel__head"><h2 class="label" id="net-limits-title">Clear a player's limits</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="limits">
        <div class="field">
          <label class="label" for="net-limits-player">Player</label>
          <?= $view->render('dev/player-select', $pick('net-limits-player')) ?>
          <span class="field__help"><?= e(sprintf('Clears the %d-second wait and the day\'s count toward %d. Their posts stay.', $wait, $perDay)) ?></span>
        </div>
        <button class="btn" type="submit">Clear their limits</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/net" aria-labelledby="net-fill-title">
      <div class="panel__head"><h2 class="label" id="net-fill-title">Fill the net</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="fill">
        <div class="field">
          <label class="label" for="net-fill-count">Test posts</label>
          <input class="input" id="net-fill-count" name="count" inputmode="numeric" autocomplete="off" required>
          <span class="field__help"><?= e(sprintf('1 to %d, one a minute up to now, across every player in turn, for paging. They count toward their players\' limits like any post.', $mostFill)) ?></span>
        </div>
        <button class="btn" type="submit">Fill the net</button>
      </div>
    </form>

    <form class="panel" method="post" action="/dev/net" aria-labelledby="net-clear-title">
      <div class="panel__head"><h2 class="label" id="net-clear-title">Clear the net</h2></div>
      <div class="panel__body">
        <?= $view->csrfField() ?>
        <input type="hidden" name="tool" value="clear">
        <p>Takes every post, reply and reaction off the net, for everyone. Follows and settings stay.</p>
        <button class="btn" type="submit">Clear the net</button>
      </div>
    </form>
  </div>

  <ul class="link-list">
    <li><a href="/net">The radio net</a></li>
    <li><a href="/dev/tools">The game's dev tools</a></li>
  </ul>
</section>
