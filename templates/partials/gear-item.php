<?php

declare(strict_types=1);

/**
 * One gear item: its name, badges (its slot or kit, the level it needs, a drop's side), its card
 * line from the content, and what it adds. Optionally what wearing it would change, as numbers,
 * and buttons. The gear screen, the swap screen, the leave confirm and a win's drop use it.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Game\Gear\GearItem $item
 * @var \FreeCountry\View\GearText $text
 * @var int $headingLevel The item name's heading level.
 * @var string $note A short line under what it adds, like "Level 5 needed". May be empty.
 * @var list<array{label: string, from: string, to: string, change: string, sign: int}> $changes What wearing it would change. May be empty.
 * @var list<array{label: string, href?: string, post?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}> $buttons May be empty.
 */

$headingTag = 'h' . max(2, min(6, $headingLevel));
?>
<article class="gear-item">
  <<?= e($headingTag) ?> class="gear-item__name"><?= e($text->name($item)) ?></<?= e($headingTag) ?>>
  <p class="gear-item__badges">
<?php /* The third badge, when there is one, is a drop's side. */ foreach ($text->badges($item) as $index => $badge): ?>
    <span class="<?= e($index === 2 ? 'badge badge--loot' : 'badge') ?>"><?= e($badge) ?></span>
<?php endforeach ?>
  </p>
  <p class="gear-item__card"><?= e($text->card($item)) ?></p>
  <p class="gear-item__adds readout"><?= e($text->adds($item)) ?></p>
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
      <tr>
        <th scope="row"><?= e($row['label']) ?></th>
        <td class="readout"><?= e($row['from']) ?></td>
        <td class="readout"><?= e($row['to']) ?></td>
        <td class="<?= e(match ($row['sign']) { 1 => 'readout text-player', -1 => 'readout text-threat', default => 'readout text-muted' }) ?>"><?= e($row['change']) ?></td>
      </tr>
<?php endforeach ?>
    </tbody>
  </table>
<?php endif ?>
<?php if ($buttons !== []): ?>
  <?= $view->render('partials/gear-buttons', ['buttons' => $buttons]) ?>
<?php endif ?>
</article>
