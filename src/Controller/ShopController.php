<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Account\Background;
use FreeCountry\Account\Player;
use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Content\Lines;
use FreeCountry\Game\DailyLine;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\OwnedItem;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Shop\Offer;
use FreeCountry\Game\Shop\Purchase;
use FreeCountry\Game\Shop\Sale;
use FreeCountry\Game\Shop\Shop;
use FreeCountry\Game\Shop\ShopRefusal;
use FreeCountry\Game\Shop\ShopRefused;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\GearText;
use FreeCountry\View\View;

/**
 * Dutch's shop, the town's scavenger.
 *
 *   GET  /shop       Dutch's line, today's captured piece, everything of his own with its price and
 *                    what it would change, the items that need a higher level, and the pack to sell.
 *   POST /shop/buy   Buy an item, into the pack or worn right away.
 *   POST /shop/sell  Sell an item from the pack.
 *
 * Dutch greets the player on arrival, a mechanic with his own lines, and answers what they do: a
 * buy, a sale, or a buy he turns down because the item needs a higher level, the player is short or
 * their pack is full. Which line of a list shows comes from the game day, so a reload shows the
 * same words. Every POST redirects, so a reload never trades again. Each form carries what its page
 * showed (Shop checks it), so a resent form, a double tap or a second tab changes nothing, and a
 * form resent by a double tap says nothing more: the next page shows what the first tap did.
 */
final class ShopController
{
    /** Dutch's dialogue file. */
    public const DIALOGUE = 'dutch';

    /**
     * Every list of Dutch's lines the shop reads. The content check holds the content folder to
     * them (ContentContract::DUTCH_FILLS).
     */
    public const LINES = ['walk_in', 'walk_in_mechanic', 'buy', 'sell', 'cant_afford', 'level_locked', 'pack_full', 'new_stock'];

    /** The name of the trade's result, carried to the next page. */
    private const RESULT = 'shop';

    /** Dutch's answer, carried to the next page as a number: the list it comes from. */
    private const ANSWERS = [1 => 'buy', 2 => 'sell', 3 => 'level_locked', 4 => 'cant_afford', 5 => 'pack_full'];

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly Shop $shop,
        private readonly GearText $text,
        private readonly ContentLoader $content,
        private readonly Flash $flash,
    ) {
    }

    public function show(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $state = $this->states->current($player->id, $now);
        $answer = $this->answer($this->flash->takeResult(self::RESULT), $state->gameDay);
        $greeting = $player->background === Background::Mechanic ? 'walk_in_mechanic' : 'walk_in';

        $offers = array_map(fn (GearItem $item): Offer => $this->shop->offerFor($state, $item), $this->shop->shelf());
        // Dutch doesn't buy boss gear, so it has no price.
        $sales = array_map(
            fn (OwnedItem $owned): array => $owned->item->isBoss()
                ? ['owned' => $owned, 'paid' => null, 'plain' => null]
                : [
                    'owned' => $owned,
                    'paid' => $this->shop->offer($state, $owned->item),
                    'plain' => $this->shop->rules()->sellPrice($owned->item, 0),
                ],
            $state->inventory->pack,
        );

        return Response::html($this->view->page('shop', [
            'pageTitle' => "Dutch's garage",
            'activeTab' => 'town',
            'player' => $player,
            'state' => $state,
            'text' => $this->text,
            'speaker' => $this->content->dialogue(self::DIALOGUE)['speaker'],
            'line' => $answer ?? $this->line($greeting, $state->gameDay, []),
            'newStock' => $this->line('new_stock', $state->gameDay, []),
            'levelLocked' => $this->line('level_locked', $state->gameDay, []),
            'captured' => $this->shop->offerFor($state, $this->shop->captured($state)),
            'available' => array_values(array_filter($offers, static fn (Offer $offer): bool => $offer->item->wearableAt($state->level))),
            'later' => array_values(array_filter($offers, static fn (Offer $offer): bool => !$offer->item->wearableAt($state->level))),
            'sales' => $sales,
            'mechanic' => $this->shop->tradePercent($state),
            'blocked' => $this->shop->blocked($state, $this->patrols->latest($player->id)),
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    public function buy(Request $request): Response
    {
        return $this->act($request, function (Player $player, \DateTimeImmutable $now) use ($request): string {
            $itemId = $request->postString('id');
            $price = Form::number($request->postString('price'));
            $carried = Form::number($request->postString('carried'));
            $stashed = Form::number($request->postString('stashed'));
            $pack = Form::number($request->postString('pack'));
            $worn = Form::number($request->postString('worn'));
            $day = $request->postString('day');
            $wear = $request->postString('wear') === '1';
            if ($itemId === null || $price === null || $carried === null || $stashed === null || $pack === null || $worn === null || $day === null) {
                throw new ShopRefused(ShopRefusal::ShopStale);
            }

            try {
                $purchase = $this->shop->buy($player->id, $itemId, $wear, $price, $carried, $stashed, $pack, $worn, $day, $now);
            } catch (ShopRefused $refused) {
                // Dutch answers the three he has words for. The price is the one the page showed.
                $line = $refused->refusal->line();
                if ($line !== null) {
                    $this->flash->setResult(self::RESULT, ['answer' => (int) array_search($line, self::ANSWERS, true), 'cost' => $price]);
                }

                throw $refused;
            }

            $this->flash->setResult(self::RESULT, ['answer' => 1, 'cost' => $purchase->cost]);

            return $this->bought($purchase);
        });
    }

    public function sell(Request $request): Response
    {
        return $this->act($request, function (Player $player, \DateTimeImmutable $now) use ($request): string {
            $row = Form::number($request->postString('item'));
            $itemId = $request->postString('id');
            $carried = Form::number($request->postString('carried'));
            if ($row === null || $itemId === null || $carried === null) {
                throw new ShopRefused(ShopRefusal::NotInPack);
            }

            $sale = $this->shop->sell($player->id, $row, $itemId, $carried, $now);
            $this->flash->setResult(self::RESULT, ['answer' => 2, 'supplies' => $sale->paid]);

            return $this->sold($sale);
        });
    }

    /**
     * Run a trade and say what happened or why not, then go back to the shop.
     *
     * @param \Closure(Player, \DateTimeImmutable): string $action Throws ShopRefused. Returns the message.
     */
    private function act(Request $request, \Closure $action): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        try {
            $message = $action($player, $now);
        } catch (ShopRefused $refused) {
            $refusal = $refused->refusal;
            // A resent form, like a double tap, doesn't hide what the first one did.
            if (!$refusal->isStale() || !$this->flash->hasNotice()) {
                $this->flash->set($refusal->isStale() ? Flash::INFO : Flash::ALERT, $refusal->message($this->shop->armory()->rules()->packSize));
            }

            return Response::redirect('/shop');
        }

        $this->flash->set(Flash::DONE, $message);

        return Response::redirect('/shop');
    }

    /**
     * "Bought: X, for 250 supplies: 140 from what you carry, then 110 from your stash. Into your
     * pack." or "... You wear it now. Into your pack: Y."
     */
    private function bought(Purchase $purchase): string
    {
        $message = sprintf('Bought: %s, for %d supplies: %s', $this->text->name($purchase->item), $purchase->cost, self::paidFrom($purchase));
        if (!$purchase->worn) {
            return $message . ' Into your pack.';
        }

        return $message . ' You wear it now.' . ($purchase->off === null ? '' : sprintf(' Into your pack: %s.', $this->text->name($purchase->off)));
    }

    /**
     * "Sold: X. Dutch paid 75 supplies, into what you carry."
     */
    private function sold(Sale $sale): string
    {
        return sprintf('Sold: %s. Dutch paid %d supplies, into what you carry.', $this->text->name($sale->item), $sale->paid);
    }

    /**
     * Where a buy's supplies came from, in words.
     */
    private static function paidFrom(Purchase $purchase): string
    {
        return match (true) {
            $purchase->fromStash === 0 => 'all from what you carry.',
            $purchase->fromCarried === 0 => 'all from your stash.',
            default => sprintf('%d from what you carry, then %d from your stash.', $purchase->fromCarried, $purchase->fromStash),
        };
    }

    /**
     * Dutch's answer to the trade that just happened, or to the buy he turned down, from the
     * result the POST left, or null when there was none.
     *
     * @param array<string, int>|null $result
     */
    private function answer(?array $result, string $day): ?string
    {
        $key = self::ANSWERS[$result['answer'] ?? 0] ?? null;
        if ($result === null || $key === null) {
            return null;
        }

        return $this->line($key, $day, array_intersect_key($result, ['cost' => 0, 'supplies' => 0]));
    }

    /**
     * The line for the game day from one of Dutch's lists, placeholders filled.
     *
     * @param array<string, int> $values
     */
    private function line(string $key, string $day, array $values): string
    {
        return Lines::fill(DailyLine::pick($this->content->dialogueLines(self::DIALOGUE, $key), $day, self::DIALOGUE . ':' . $key), $values);
    }
}
