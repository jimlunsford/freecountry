<?php

declare(strict_types=1);

/**
 * Dutch's garage, the town's scavenger: Dutch's line for the moment, today's captured piece, his
 * weapons, armor and kit the player's level can wear, each with its price and what wearing it
 * would change, then the items that need a higher level, and the pack, to sell.
 *
 * Every item the player's level can wear has two buttons: Buy, into the pack, and Buy and wear it.
 * When the player is short or the pack is full, the buttons stay live and their notes say so, and
 * a tap gets Dutch's answer. Only an open fight or event, or a captured piece bought already
 * today, turns them off. Newest first in each slot, so the upgrade is on top.
 *
 * @var \FreeCountry\View\View $view
 * @var \FreeCountry\Account\Player $player
 * @var \FreeCountry\Game\PlayerState $state
 * @var \FreeCountry\View\GearText $text
 * @var string $speaker
 * @var string $line Dutch's line for the moment, placeholders filled.
 * @var string $newStock Dutch's line for today's captured piece.
 * @var string $levelLocked Dutch's line for the items that need a higher level.
 * @var \FreeCountry\Game\Shop\Offer $captured Today's captured piece.
 * @var list<\FreeCountry\Game\Shop\Offer> $available Dutch's own items the player's level can wear, in shelf order.
 * @var list<\FreeCountry\Game\Shop\Offer> $later Dutch's own items that need a higher level, in shelf order.
 * @var list<array{owned: \FreeCountry\Game\Gear\OwnedItem, paid: int|null, plain: int|null}> $sales The pack, with what Dutch pays for each item: null for boss gear, which he doesn't buy.
 * @var int $mechanic The player's better trades, in percent: the mechanic's, or 0.
 * @var \FreeCountry\Game\Shop\ShopRefusal|null $blocked Why nothing can be bought or sold now.
 * @var array{kind: string, text: string}|null $flash
 * @var string $resetTime
 * @var string $resetZone
 * @var int $secondsLeft
 * @var string $feedTime
 * @var string $feedZone
 */

use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Shop\Offer;
use FreeCountry\Game\Shop\ShopRefusal;

$inventory = $state->inventory;

// A price in words, and for a mechanic what everyone else pays.
$priceText = static fn (int $price, int $plain): string => $price === $plain
    ? sprintf('%s supplies', number_format($price))
    : sprintf('%s supplies (%s to others)', number_format($price), number_format($plain));

// A buy's two buttons. Each form carries what the page showed, and Shop refuses it if anything
// changed since. Dutch answers a short player or a full pack, so those buttons still post.
$buyButtons = static function (Offer $offer) use ($state, $inventory, $blocked, $text): array {
    $label = ['Buy', 'Buy and wear it'];
    if ($blocked !== null) {
        return [
            ['label' => $label[0], 'disabled' => true, 'note' => $blocked->note()],
            ['label' => $label[1], 'disabled' => true, 'note' => $blocked->note()],
        ];
    }

    $worn = $inventory->worn($offer->item->slot);
    $signs = array_column($text->changes($state->stats, $offer->item), 'sign');
    $better = in_array(1, $signs, true) && !in_array(-1, $signs, true);
    $buttons = [];
    foreach ([false, true] as $wear) {
        $refusal = $wear ? $offer->toWear : $offer->toPack;
        if ($refusal !== null && $refusal->line() === null) {
            $buttons[] = ['label' => $label[(int) $wear], 'disabled' => true, 'note' => $refusal->note()];
            continue;
        }
        $buttons[] = [
            'label' => $label[(int) $wear],
            'post' => '/shop/buy',
            'fields' => [
                'id' => $offer->item->id,
                'price' => (string) $offer->price,
                'carried' => (string) $state->supplies,
                'stashed' => (string) $state->stashed,
                'pack' => (string) $inventory->packCount(),
                'worn' => (string) ($worn->id ?? 0),
                'day' => $state->gameDay,
                'wear' => $wear ? '1' : '0',
            ],
            'note' => $refusal?->note() ?? match (true) {
                !$wear => 'Into your pack',
                $worn === null => 'You wear it now',
                default => 'What you wear now goes in your pack',
            },
            'primary' => $wear && $better && $refusal === null,
        ];
    }

    return $buttons;
};

// One item on the shelf, with its price, what wearing it would change, and its buttons.
$shelfItem = static fn (Offer $offer, string $note): string => $view->render('partials/piece', [
    'item' => $offer->item,
    'text' => $text,
    'headingLevel' => 3,
    'price' => $priceText($offer->price, $offer->plainPrice),
    'note' => $note,
    'changes' => $text->changes($state->stats, $offer->item),
    'buttons' => $buyButtons($offer),
]);

// Dutch's own: the newest of each kind on top, and the older stock folded away under it.
$shelf = static function (Slot $slot) use ($available): array {
    $newest = [];
    $older = [];
    foreach ($available as $offer) {
        if ($offer->item->slot !== $slot) {
            continue;
        }
        $kind = $offer->item->kit->value ?? $slot->value;
        $older[$kind] ??= [];
        if (isset($newest[$kind])) {
            array_unshift($older[$kind], $newest[$kind]);
        }
        $newest[$kind] = $offer;
    }

    return [array_values($newest), array_merge(...array_values($older))];
};
$panels = ['shop-weapons' => ['Weapons', Slot::Weapon], 'shop-armor' => ['Armor', Slot::Armor], 'shop-kit' => ['Kit', Slot::Kit]];

// The rust button is an upgrade the player can pay for. With none on the shelf, it's Town.
$upgrade = array_filter([$captured, ...$available], static fn (Offer $offer): bool => array_filter($buyButtons($offer), static fn (array $button): bool => $button['primary'] ?? false) !== []) !== [];

// A row for what needs a higher level.
$laterRows = static function (Offer ...$offers) use ($text, $priceText): string {
    $html = '<ul class="wares">';
    foreach ($offers as $offer) {
        $html .= '<li class="ware"><span class="ware__name">' . e($text->name($offer->item)) . '</span> '
            . '<span class="ware__do badge">' . e(sprintf('Level %d', $offer->item->level)) . '</span> '
            . '<span class="ware__adds readout">' . e($text->adds($offer->item)) . '</span> '
            . '<span class="ware__price">' . e($priceText($offer->price, $offer->plainPrice)) . '</span></li>';
    }

    return $html . '</ul>';
};
$next = $later === [] ? 0 : min(array_map(static fn (Offer $offer): int => $offer->item->level, $later));
$soon = array_values(array_filter($later, static fn (Offer $offer): bool => $offer->item->level === $next));
$further = array_values(array_filter($later, static fn (Offer $offer): bool => $offer->item->level !== $next));
?>
<div class="scr scr--shelf scr--shop">
  <div class="scr__side">
    <?= $view->render('partials/view', ['title' => 'Dutch\'s garage', 'art' => 'scene-garage', 'alt' => 'A garage with its door half up: a workbench under a hanging bulb, tools on a pegboard, crates of gear.', 'left' => ['Live', 'Town'], 'feed' => 'Feed 04', 'right' => ['Scavenger', $feedTime . ' ' . $feedZone], 'live' => true, 'tall' => false, 'spoken' => 'Town']) ?>
<?php if ($flash !== null): ?>
    <?= $view->render('partials/notice', $flash) ?>
<?php endif ?>
<?php if ($blocked !== null): ?>
    <?= $view->render('partials/notice', ['kind' => 'alert', 'text' => $blocked->message($inventory->packSize)]) ?>
<?php endif ?>
    <?= $view->render('partials/voice', ['id' => 'dutch-title', 'headingLevel' => 2, 'title' => 'Scavenger', 'speaker' => $speaker, 'line' => $line, 'art' => 'portrait-dutch']) ?>
    <?= $view->render('partials/tally', ['state' => $state, 'secondsLeft' => $secondsLeft, 'resetTime' => $resetTime, 'resetZone' => $resetZone]) ?>
    <nav class="jump" aria-label="The shelves">
      <a href="#shop-weapons">Weapons</a><a href="#shop-armor">Armor</a><a href="#shop-kit">Kit</a><a href="#shop-sell">Sell</a><?php if ($later !== []): ?><a href="#shop-later">Later</a><?php endif ?>
    </nav>
  </div>
  <div class="scr__shelf">
    <section class="panel shop-captured" aria-labelledby="shop-captured">
      <div class="panel__head"><h2 class="label" id="shop-captured">Captured piece</h2><span class="badge badge--loot">Today only</span></div>
      <div class="panel__body">
        <p class="quip"><span class="label"><?= e($speaker) ?></span> <?= e($newStock) ?></p>
        <?= $shelfItem($captured, sprintf($state->boughtCapturedToday() ? 'You bought today\'s. A new one at %s %s.' : 'One a day. A new one at %s %s.', $resetTime, $resetZone)) ?>
      </div>
    </section>
<?php foreach ($panels as $id => [$title, $slot]): ?>
<?php [$newest, $older] = $shelf($slot); ?>
    <section class="panel shelf--<?= e($slot->value) ?>" aria-labelledby="<?= e($id) ?>">
      <div class="panel__head"><h2 class="label" id="<?= e($id) ?>"><?= e($title) ?></h2></div>
      <div class="panel__body">
        <div class="pieces"><?php foreach ($newest as $offer): ?><?= $shelfItem($offer, '') ?><?php endforeach ?></div>
<?php if ($older !== []): ?>
        <details class="shop-older"><summary><?= e(sprintf('Older stock: %d', count($older))) ?></summary><div class="pieces"><?php foreach ($older as $offer): ?><?= $shelfItem($offer, '') ?><?php endforeach ?></div></details>
<?php endif ?>
      </div>
    </section>
<?php endforeach ?>
    <section class="panel shelf--sell" aria-labelledby="shop-sell">
      <div class="panel__head"><h2 class="label" id="shop-sell">Sell from your pack</h2><span class="readout"><?= e(sprintf('%d/%d', count($sales), $inventory->packSize)) ?><span class="sr-only"> items</span></span></div>
      <div class="panel__body">
<?php if ($sales === []): ?>
        <p>Your pack is empty. Dutch buys only what is in your pack, never what you wear.</p>
<?php else: ?>
        <ul class="wares">
<?php foreach ($sales as ['owned' => $owned, 'paid' => $paid, 'plain' => $plain]): ?>
<?php
    $refusal = $paid === null || $plain === null ? ShopRefusal::BossGear : $blocked;
    $button = $refusal !== null
        ? ['label' => 'Sell', 'disabled' => true, 'note' => $refusal->note()]
        : ['label' => 'Sell', 'post' => '/shop/sell', 'fields' => ['item' => (string) $owned->id, 'id' => $owned->item->id, 'carried' => (string) $state->supplies]];
?>
          <li class="ware"><span class="ware__name"><?= e($text->name($owned->item)) ?></span> <span class="ware__do"><?= $view->render('partials/gear-buttons', ['buttons' => [$button]]) ?></span> <span class="ware__adds readout"><?= e($text->adds($owned->item)) ?></span> <span class="ware__price"><?= e($paid === null || $plain === null ? ShopRefusal::BossGear->message($inventory->packSize) : 'Dutch pays ' . $priceText($paid, $plain)) ?></span></li>
<?php endforeach ?>
        </ul>
<?php endif ?>
      </div>
    </section>
<?php if ($later !== []): ?>
    <section class="panel shelf--later" aria-labelledby="shop-later">
      <div class="panel__head"><h2 class="label" id="shop-later">Later</h2></div>
      <div class="panel__body">
        <p class="quip"><span class="label"><?= e($speaker) ?></span> <?= e($levelLocked) ?></p>
        <?= $laterRows(...$soon) ?>
<?php if ($further !== []): ?>
        <details class="shop-older"><summary><?= e(sprintf('Further off: %d', count($further))) ?></summary><?= $laterRows(...$further) ?></details>
<?php endif ?>
      </div>
    </section>
<?php endif ?>
    <div class="scr__foot">
      <div class="scr__after">
        <p class="aside">Dutch sells his own gear, and one captured piece a day. He buys what is in your pack. You pay from what you carry first, then your stash.</p>
<?php if ($mechanic > 0): ?>
        <p class="aside"><?= e(sprintf('You know engines and Dutch knows it: you pay %1$d%% less, and he pays you %1$d%% more.', $mechanic)) ?></p>
<?php endif ?>
        <?= $view->render('partials/gauges', ['state' => $state]) ?>
      </div>
      <div class="scr__go scr__go--snug">
        <?= $view->render('partials/button', ['b' => ['label' => 'Town', 'href' => '/town', 'primary' => !$upgrade], 'class' => 'scr__lead', 'index' => '01']) ?>
        <?= $view->render('partials/button', ['b' => ['label' => 'Gear', 'href' => '/gear'], 'class' => 'btn--compact', 'index' => '02']) ?>
        <?= $view->render('partials/button', ['b' => ['label' => 'Patrol', 'href' => '/patrol'], 'class' => 'btn--compact', 'index' => '03']) ?>
      </div>
    </div>
  </div>
</div>
