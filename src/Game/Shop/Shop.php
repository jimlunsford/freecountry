<?php

declare(strict_types=1);

namespace FreeCountry\Game\Shop;

use FreeCountry\Database\Database;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\OwnedItem;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Patrol\Patrol;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Support\Logger;

/**
 * Dutch's shop (decision 45): everything of Dutch's own, always on the shelf, and one captured
 * faction piece a game day. A player buys into the pack, or wears what they buy right away, and
 * sells Dutch what is in their pack. Prices come from ShopRules, with the mechanic's better trades.
 *
 * A buy pays from carried supplies first, then the stash, as the aid station does. What Dutch pays
 * goes to carried supplies. Nothing is ever sold that the player wears, or a drop still waiting on
 * the result screen: only the pack. The captured piece can be bought once a game day.
 *
 * Each buy and sell runs in one transaction that locks the player's game day, then their patrol,
 * then their gear (PlayerStates::lock()), the order every gear action locks them in, and refuses
 * while a fight or an event is open. Its form carries what the page showed: the supplies carried
 * and stashed and how many items the pack held, the price, and for a buy worn, what was worn in
 * the item's slot. A sale names the pack item by row id and item id. A form for anything else is
 * refused, so a resent form, a double tap or a second tab can never buy twice, sell twice, or make
 * or lose a supply.
 */
final class Shop
{
    public function __construct(
        private readonly Database $db,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly ShopRules $rules,
        private readonly Logger $logger,
    ) {
    }

    public function rules(): ShopRules
    {
        return $this->rules;
    }

    public function armory(): Armory
    {
        return $this->states->armory();
    }

    /**
     * The player's better trades with Dutch, in percent: the mechanic's, or 0.
     */
    public function tradePercent(PlayerState $state): int
    {
        return $this->states->rules()->bonuses()->tradePercent($state->background());
    }

    /**
     * Why nothing can be bought or sold now, or null when it can.
     */
    public function blocked(PlayerState $state, ?Patrol $latest): ?ShopRefusal
    {
        return match (true) {
            $latest?->status === PatrolStatus::Fight => ShopRefusal::FightOpen,
            $latest?->status === PatrolStatus::Event => ShopRefusal::EventOpen,
            $state->runOpen => ShopRefusal::RunOpen,
            default => null,
        };
    }

    /**
     * Everything of Dutch's own, in shelf order: his weapons and armor, lowest tier first, then each
     * kind of kit, lowest grade first.
     *
     * @return list<GearItem>
     */
    public function shelf(): array
    {
        $armory = $this->armory();
        $rules = $armory->rules();
        $items = [];
        foreach ([Slot::Weapon, Slot::Armor] as $slot) {
            foreach (range(1, $rules->tiers()) as $tier) {
                $items[] = $armory->dutch($slot, $tier);
            }
        }
        foreach (KitKind::cases() as $kind) {
            foreach (range(1, $rules->grades($kind)) as $grade) {
                $items[] = $armory->kit($kind, $grade);
            }
        }

        return $items;
    }

    /**
     * Today's captured piece for the player: the game day's side and slot at their tier.
     */
    public function captured(PlayerState $state): GearItem
    {
        return CapturedPiece::item($this->armory(), $state->gameDay, $this->armory()->rules()->tier($state->level));
    }

    /**
     * What the item costs the player.
     */
    public function price(PlayerState $state, GearItem $item): int
    {
        return $this->rules->buyPrice($item, $this->tradePercent($state));
    }

    /**
     * What Dutch pays the player for the item.
     */
    public function offer(PlayerState $state, GearItem $item): int
    {
        return $this->rules->sellPrice($item, $this->tradePercent($state));
    }

    /**
     * The item as the player finds it on the shelf: its prices and why it can't be bought now.
     */
    public function offerFor(PlayerState $state, GearItem $item): Offer
    {
        return new Offer(
            $item,
            $this->price($state, $item),
            $this->rules->buyPrice($item, 0),
            $this->refusal($state, $item, false),
            $this->refusal($state, $item, true),
        );
    }

    /**
     * Why the player can't buy the item now, into the pack or worn, or null when they can. The
     * item must be on the shelf: Dutch's own, or today's captured piece.
     */
    public function refusal(PlayerState $state, GearItem $item, bool $wear): ?ShopRefusal
    {
        $inventory = $state->inventory;

        return match (true) {
            !$item->wearableAt($state->level) => ShopRefusal::AboveLevel,
            $item->isDrop() && $state->boughtCapturedToday() => ShopRefusal::CapturedBought,
            $state->supplies + $state->stashed < $this->price($state, $item) => ShopRefusal::CantAfford,
            // Worn, it needs room only for what comes off.
            ($wear ? $inventory->worn($item->slot) !== null : true) && $inventory->packFull() => ShopRefusal::PackFull,
            default => null,
        };
    }

    /**
     * Buy an item, into the pack or worn. Worn, what was worn in its slot goes in the pack.
     *
     * @param string $itemId The item, as the page showed it.
     * @param bool $wear Wear it right away.
     * @param int $price The price the page showed.
     * @param int $carried The carried supplies the page was shown with.
     * @param int $stashed The stashed supplies the page was shown with.
     * @param int $pack How many items the page showed in the pack.
     * @param int $wornRow The row id of what the page showed worn in the item's slot, 0 for nothing.
     *     Only a buy worn checks it.
     * @param string $gameDay The game day the page was shown on. The captured piece is that day's.
     * @throws ShopRefused
     */
    public function buy(
        int $playerId,
        string $itemId,
        bool $wear,
        int $price,
        int $carried,
        int $stashed,
        int $pack,
        int $wornRow,
        string $gameDay,
        \DateTimeImmutable $now,
    ): Purchase {
        return $this->db->transaction(function () use ($playerId, $itemId, $wear, $price, $carried, $stashed, $pack, $wornRow, $gameDay, $now): Purchase {
            [$state] = $this->open($playerId, $now);
            $inventory = $state->inventory;
            // A resent form, like a double tap, finds the supplies already spent and the pack changed.
            if ($state->supplies !== $carried || $state->stashed !== $stashed || $inventory->packCount() !== $pack) {
                throw new ShopRefused(ShopRefusal::ShopStale);
            }

            $item = $this->onShelf($state, $itemId, $gameDay);
            $off = $inventory->worn($item->slot);
            if ($wear && ($off->id ?? 0) !== $wornRow) {
                throw new ShopRefused(ShopRefusal::ShopStale);
            }
            if ($this->price($state, $item) !== $price) {
                throw new ShopRefused(ShopRefusal::ShopStale);
            }
            $refusal = $this->refusal($state, $item, $wear);
            if ($refusal !== null) {
                throw new ShopRefused($refusal);
            }

            $fromCarried = min($state->supplies, $price);
            $fromStash = $price - $fromCarried;
            $this->states->save($state->with(
                supplies: $state->supplies - $fromCarried,
                stashed: $state->stashed - $fromStash,
                capturedOn: $item->isDrop() ? $state->gameDay : null,
            ), $now);

            $inventories = $this->states->inventories();
            $row = $inventories->add($playerId, $item, false, $now);
            if ($wear) {
                $inventories->wear($playerId, new OwnedItem($row, $item, false), $off);
            }
            $purchase = new Purchase($item, $price, $fromCarried, $fromStash, $wear, $wear ? $off?->item : null);

            // One line for every trade, for balance checks. No names, no emails.
            $this->logger->info('Shop buy', [
                'player_id' => $playerId,
                'level' => $state->level,
                'item' => $item->id,
                'captured' => $item->isDrop(),
                'worn' => $wear,
                'off' => $purchase->off?->id,
                'cost' => $price,
                'from_carried' => $fromCarried,
                'from_stash' => $fromStash,
                'carried_now' => $state->supplies - $fromCarried,
                'stashed_now' => $state->stashed - $fromStash,
            ]);

            return $purchase;
        });
    }

    /**
     * Sell an item from the pack. What Dutch pays goes to carried supplies. He doesn't buy boss
     * gear (decision 64).
     *
     * @param int $itemRow The pack item's row id, as the page showed it.
     * @param string $itemId Its item id, as the page showed it.
     * @param int $carried The carried supplies the page was shown with.
     * @throws ShopRefused
     */
    public function sell(int $playerId, int $itemRow, string $itemId, int $carried, \DateTimeImmutable $now): Sale
    {
        return $this->db->transaction(function () use ($playerId, $itemRow, $itemId, $carried, $now): Sale {
            [$state] = $this->open($playerId, $now);
            $owned = $state->inventory->find($itemRow);
            // Only the pack: never what is worn, and never a drop still waiting, which isn't owned yet.
            if ($owned === null || $owned->worn || $owned->item->id !== $itemId) {
                throw new ShopRefused(ShopRefusal::NotInPack);
            }
            if ($owned->item->isBoss()) {
                throw new ShopRefused(ShopRefusal::BossGear);
            }
            if ($state->supplies !== $carried) {
                throw new ShopRefused(ShopRefusal::ShopStale);
            }
            $paid = $this->offer($state, $owned->item);
            if ($state->supplies + $paid > PlayerStates::MAX_SUPPLIES) {
                throw new ShopRefused(ShopRefusal::TooMuch);
            }

            $this->states->inventories()->leave($playerId, $owned);
            $this->states->save($state->with(supplies: $state->supplies + $paid), $now);

            $this->logger->info('Shop sell', [
                'player_id' => $playerId,
                'level' => $state->level,
                'item' => $owned->item->id,
                'paid' => $paid,
                'carried_now' => $state->supplies + $paid,
            ]);

            return new Sale($owned->item, $paid);
        });
    }

    /**
     * Lock the player's day, patrol and gear, and refuse while a fight or an event is open.
     *
     * @return array{PlayerState, ?Patrol}
     * @throws ShopRefused
     */
    private function open(int $playerId, \DateTimeImmutable $now): array
    {
        $state = $this->states->lock($playerId, $now);
        $latest = $this->patrols->lockLatest($playerId);
        $blocked = $this->blocked($state, $latest);
        if ($blocked !== null) {
            throw new ShopRefused($blocked);
        }

        return [$state, $latest];
    }

    /**
     * The item a buy's form named, if it is on the shelf now: one of Dutch's own, or the captured
     * piece of the player's game day, at their tier.
     *
     * @throws ShopRefused
     */
    private function onShelf(PlayerState $state, string $itemId, string $gameDay): GearItem
    {
        $item = $this->armory()->find($itemId) ?? throw new ShopRefused(ShopRefusal::NotOnShelf);
        if (!$item->isDrop()) {
            return $item;
        }
        if ($gameDay !== $state->gameDay) {
            throw new ShopRefused(ShopRefusal::CapturedGone);
        }
        if ($this->captured($state)->id !== $item->id) {
            throw new ShopRefused(ShopRefusal::NotOnShelf);
        }

        return $item;
    }
}
