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
$shelfItem = static fn (Offer $offer, string $note): string => $view->render('partials/gear-item', [
    'item' => $offer->item,
    'text' => $text,
    'headingLevel' => 3,
    'price' => $priceText($offer->price, $offer->plainPrice),
    'note' => $note,
    'changes' => $text->changes($state->stats, $offer->item),
    'buttons' => $buyButtons($offer),
]);

$bodyHtml = $flash === null ? '' : $view->render('partials/notice', $flash);
if ($blocked !== null) {
    $bodyHtml .= $view->render('partials/notice', ['kind' => 'alert', 'text' => $blocked->message($inventory->packSize)]);
}
$bodyHtml .= $view->render('partials/status', [
    'state' => $state,
    'resetTime' => $resetTime,
    'resetZone' => $resetZone,
    'secondsLeft' => $secondsLeft,
]);
$bodyHtml .= $view->render('partials/voice', [
    'id' => 'dutch-title',
    'headingLevel' => 2,
    'title' => 'Scavenger',
    'speaker' => $speaker,
    'line' => $line,
    'art' => 'portrait-dutch',
]);

// Today's captured piece: the same side and slot for everyone, at each player's tier.
$bodyHtml .= '<section class="panel gear-panel shop-captured" aria-labelledby="shop-captured">'
    . '<div class="panel__head"><h2 class="label" id="shop-captured">Captured piece</h2><span class="badge badge--loot">Today only</span></div>'
    . '<div class="panel__body gear-list">'
    . '<p class="shop-says"><span class="label">' . e($speaker) . '</span> ' . e($newStock) . '</p>'
    . $shelfItem($captured, $state->boughtCapturedToday()
        ? sprintf('You bought today\'s. A new one at %s %s.', $resetTime, $resetZone)
        : sprintf('One a day. A new one at %s %s.', $resetTime, $resetZone))
    . '</div></section>';

// Dutch's own: the newest weapon, the newest armor and the newest of each kind of kit on top, and
// the older stock folded away under them. Each opens with no JavaScript.
$panels = [
    'shop-weapons' => ['Weapons', Slot::Weapon],
    'shop-armor' => ['Armor', Slot::Armor],
    'shop-kit' => ['Kit', Slot::Kit],
];
foreach ($panels as $id => [$title, $slot]) {
    // Shelf order is kind by kind, lowest first, so a newer offer of a kind pushes the one before
    // it into the older stock. The older stock shows kind by kind, newest first.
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
    $older = array_merge(...array_values($older));
    $bodyHtml .= '<section class="panel gear-panel" aria-labelledby="' . e($id) . '">'
        . '<div class="panel__head"><h2 class="label" id="' . e($id) . '">' . e($title) . '</h2></div>'
        . '<div class="panel__body gear-list">';
    foreach ($newest as $offer) {
        $bodyHtml .= $shelfItem($offer, '');
    }
    if ($older !== []) {
        $bodyHtml .= '<details class="shop-older"><summary>' . e(sprintf('Older stock: %d', count($older))) . '</summary>'
            . '<div class="gear-list">';
        foreach ($older as $offer) {
            $bodyHtml .= $shelfItem($offer, '');
        }
        $bodyHtml .= '</div></details>';
    }
    $bodyHtml .= '</div></section>';
}

// What needs a higher level: what it needs and what it costs, and no buttons. The next level's
// items show, and the ones further off fold away.
if ($later !== []) {
    $next = min(array_map(static fn (Offer $offer): int => $offer->item->level, $later));
    $laterRows = static function (Offer ...$offers) use ($text, $priceText): string {
        $html = '<ul class="shop-rows">';
        foreach ($offers as $offer) {
            $html .= '<li class="shop-row">'
                . '<span class="shop-row__name">' . e($text->name($offer->item)) . '</span>'
                . '<span class="shop-row__side badge">' . e(sprintf('Level %d', $offer->item->level)) . '</span>'
                . '<span class="shop-row__adds readout">' . e($text->adds($offer->item)) . '</span>'
                . '<span class="shop-row__price">' . e($priceText($offer->price, $offer->plainPrice)) . '</span>'
                . '</li>';
        }

        return $html . '</ul>';
    };
    $soon = array_values(array_filter($later, static fn (Offer $offer): bool => $offer->item->level === $next));
    $further = array_values(array_filter($later, static fn (Offer $offer): bool => $offer->item->level !== $next));
    $bodyHtml .= '<section class="panel gear-panel" aria-labelledby="shop-later">'
        . '<div class="panel__head"><h2 class="label" id="shop-later">Later</h2></div>'
        . '<div class="panel__body gear-list">'
        . '<p class="shop-says"><span class="label">' . e($speaker) . '</span> ' . e($levelLocked) . '</p>'
        . $laterRows(...$soon);
    if ($further !== []) {
        $bodyHtml .= '<details class="shop-older"><summary>' . e(sprintf('Further off: %d', count($further))) . '</summary>'
            . $laterRows(...$further) . '</details>';
    }
    $bodyHtml .= '</div></section>';
}

// The pack: what Dutch pays for each item. Never what is worn, never a drop still waiting.
$bodyHtml .= '<section class="panel gear-panel" aria-labelledby="shop-sell">'
    . '<div class="panel__head"><h2 class="label" id="shop-sell">Sell from your pack</h2>'
    . '<span class="readout">' . e(sprintf('%d/%d', count($sales), $inventory->packSize)) . '<span class="sr-only"> items</span></span></div>'
    . '<div class="panel__body gear-list">';
if ($sales === []) {
    $bodyHtml .= '<p>Your pack is empty. Dutch buys only what is in your pack, never what you wear.</p>';
} else {
    $bodyHtml .= '<ul class="shop-rows">';
    foreach ($sales as ['owned' => $owned, 'paid' => $paid, 'plain' => $plain]) {
        $refusal = $paid === null || $plain === null ? ShopRefusal::BossGear : $blocked;
        $button = $refusal !== null
            ? ['label' => 'Sell', 'disabled' => true, 'note' => $refusal->note()]
            : [
                'label' => 'Sell',
                'post' => '/shop/sell',
                'fields' => ['item' => (string) $owned->id, 'id' => $owned->item->id, 'carried' => (string) $state->supplies],
            ];
        $bodyHtml .= '<li class="shop-row">'
            . '<span class="shop-row__name">' . e($text->name($owned->item)) . '</span>'
            . $view->render('partials/gear-buttons', ['buttons' => [$button]])
            . '<span class="shop-row__adds readout">' . e($text->adds($owned->item)) . '</span>'
            . '<span class="shop-row__price">' . e($paid === null || $plain === null ? ShopRefusal::BossGear->message($state->inventory->packSize) : 'Dutch pays ' . $priceText($paid, $plain)) . '</span>'
            . '</li>';
    }
    $bodyHtml .= '</ul>';
}
$bodyHtml .= '</div></section>';

$paragraphs = ['Dutch sells his own gear, and one captured piece a day. He buys what is in your pack. You pay from what you carry first, then your stash.'];
if ($mechanic > 0) {
    $paragraphs[] = sprintf('You know engines and Dutch knows it: you pay %1$d%% less, and he pays you %1$d%% more.', $mechanic);
}
?>
<?= $view->scene([
    'kicker' => 'Town',
    'heading' => 'Dutch\'s garage',
    'art' => 'scene-garage',
    'artAlt' => 'A garage with its door half up: a workbench under a hanging bulb, tools on a pegboard, crates of gear.',
    'hud' => ['Live', 'Feed 04', 'Scavenger', $feedTime . ' ' . $feedZone],
    'live' => true,
    'paragraphs' => $paragraphs,
    'bodyHtml' => $bodyHtml,
    'actions' => [
        ['label' => 'Town', 'href' => '/town', 'primary' => true],
        ['label' => 'Gear', 'href' => '/gear'],
        ['label' => 'Patrol', 'href' => '/patrol'],
    ],
]) ?>
