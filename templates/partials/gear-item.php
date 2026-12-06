<?php

declare(strict_types=1);

/**
 * One gear item: its name, badges (its slot or kit, the level it needs, a drop's side or "Boss
 * gear"), its card line from the content, and what it adds. Boss gear shows its art above.
 * Optionally its price, what wearing it would change, as numbers with an arrow, up for better and
 * down for worse, and buttons. The gear screen, the swap screen, the leave confirm, a win's drop
 * and Dutch's shop use it.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\Gear\GearItem $item
 * @var \FreeCountry\View\GearText $text
 * @var int $headingLevel The item name's heading level.
 * @var string $price What it costs, like "250 supplies". Empty off the shop.
 * @var string $note A short line under what it adds, like "Level 5 needed". May be empty.
 * @var list<array{label: string, from: string, to: string, change: string, sign: int}> $changes What wearing it would change. May be empty.
 * @var list<array{label: string, href?: string, post?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}> $buttons May be empty.
 */

$headingTag = 'h' . max(2, min(6, $headingLevel));
?>
<article class="gear-item">
<?php if ($item->isBoss()): ?>
  <?= $view->art('item-' . $item->id, '', 'gear-item__art') ?>
<?php endif ?>
  <<?= e($headingTag) ?> class="gear-item__name"><?= e($text->name($item)) ?></<?= e($headingTag) ?>>
  <p class="gear-item__badges">
<?php /* The third badge, when there is one, is a drop's side or "Boss gear". */ foreach ($text->badges($item) as $index => $badge): ?>
    <span class="<?= e($index === 2 ? 'badge badge--loot' : 'badge') ?>"><?= e($badge) ?></span>
<?php endforeach ?>
  </p>
  <p class="gear-item__card"><?= e($text->card($item)) ?></p>
  <p class="gear-item__adds readout"><?= e($text->adds($item)) ?></p>
<?php if ($price !== ''): ?>
  <p class="gear-item__price"><span class="sr-only">Price: </span><?= e($price) ?></p>
<?php endif ?>
<?php if ($note !== ''): ?>
  <p class="gear-item__note"><?= e($note) ?></p>
<?php endif ?>
<?php if ($changes !== []): ?>
  <table class="changes">
    <caption class="label">If you wear it</caption>
    <thead>
      <tr><th scope="col"><span class="sr-only">Number</span></th><th scope="col">Now</th><th scope="col">Then</th><th scope="col">Change</th></tr>
    </thead>
    <tbody>
<?php foreach ($changes as $row): ?>
<?php /* Green with an up arrow for better, red with a down arrow for worse, and a word for screen readers. */
    [$changeClass, $arrow, $word] = match ($row['sign']) {
        1 => ['readout text-player', "\u{2191}", 'better'],
        -1 => ['readout text-threat', "\u{2193}", 'worse'],
        default => ['readout text-muted', '', ''],
    }; ?>
      <tr>
        <th scope="row"><?= e($row['label']) ?></th>
        <td class="readout"><?= e($row['from']) ?></td>
        <td class="readout"><?= e($row['to']) ?></td>
        <td class="<?= e($changeClass) ?>"><?php if ($arrow !== ''): ?><span class="change-arrow" aria-hidden="true"><?= e($arrow) ?></span> <?php endif ?><?= e($row['change']) ?><?php if ($word !== ''): ?><span class="sr-only">, <?= e($word) ?></span><?php endif ?></td>
      </tr>
<?php endforeach ?>
    </tbody>
  </table>
<?php endif ?>
<?php if ($buttons !== []): ?>
  <?= $view->render('partials/gear-buttons', ['buttons' => $buttons]) ?>
<?php endif ?>
</article>
