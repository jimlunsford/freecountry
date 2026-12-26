<?php

declare(strict_types=1);

/**
 * One piece of gear on the gear and garage screens: its name and what it adds, its badges and its
 * price, its card line, what wearing it would change, and its buttons. In a list of what you own
 * the buttons sit beside the name. On a shelf they go under it.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\Gear\GearItem $item
 * @var \FreeCountry\View\GearText $text
 * @var int $headingLevel
 * @var string|null $price
 * @var string|null $note
 * @var list<array{label: string, from: string, to: string, change: string, sign: int}>|null $changes
 * @var list<array{label: string, href?: string, post?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}>|null $buttons
 * @var bool|null $beside The buttons go beside the name.
 */

$tag = 'h' . max(2, min(6, $headingLevel));
$price ??= '';
$note ??= '';
$changes ??= [];
$buttons ??= [];
?>
<article class="piece<?= e(($beside ?? false) ? ' piece--beside' : '') ?><?= e($item->isBoss() ? ' piece--boss' : '') ?>">
<?php if ($item->isBoss()): ?>
  <?= $view->art('item-' . $item->id, '', 'piece__art') ?>
<?php endif ?>
  <div class="piece__top">
    <<?= e($tag) ?> class="piece__name"><?= e($text->name($item)) ?></<?= e($tag) ?>>
    <p class="piece__adds readout"><?= e($text->adds($item)) ?></p>
  </div>
  <div class="piece__sub">
    <p class="piece__badges"><?php foreach ($text->badges($item) as $index => $badge): ?><span class="<?= e($index === 2 ? 'badge badge--loot' : 'badge') ?>"><?= e($badge) ?></span> <?php endforeach ?></p>
<?php if ($price !== ''): ?>
    <p class="piece__price"><span class="sr-only">Price: </span><?= e($price) ?></p>
<?php endif ?>
  </div>
  <p class="piece__card"><?= e($text->card($item)) ?></p>
<?php if ($note !== ''): ?>
  <p class="piece__note"><?= e($note) ?></p>
<?php endif ?>
<?php if ($changes !== []): ?>
  <table class="changes">
    <thead>
      <tr><th scope="col">If you wear it <span class="sr-only">Number</span></th><th scope="col">Now</th><th scope="col">Then</th><th scope="col">Change</th></tr>
    </thead>
    <tbody>
<?php foreach ($changes as $row): ?>
<?php [$changeClass, $arrow, $word] = match ($row['sign']) {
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
