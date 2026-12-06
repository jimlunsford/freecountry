<?php

declare(strict_types=1);

namespace FreeCountry\Game\Shop;

use FreeCountry\Game\PlayerStates;

/**
 * Why Dutch turned down a buy or a sell. Nothing changed. The shop says it in plain words, and for
 * three of them Dutch says it too: the item needs a higher level, the player is short, or their
 * pack is full.
 */
enum ShopRefusal: string
{
    /** A fight is open. The shop waits until it is over. */
    case FightOpen = 'fight-open';

    /** An event on patrol waits for a choice. */
    case EventOpen = 'event-open';

    /** A boss run is on. It ends only in a win or a loss. */
    case RunOpen = 'run-open';

    /** Dutch doesn't buy boss gear (decision 64). */
    case BossGear = 'boss-gear';

    /** The form was for other supplies or gear than the player has now: a resent form or a second tab. */
    case ShopStale = 'shop-stale';

    /** The item isn't on Dutch's shelf now, or the form named no item he has. */
    case NotOnShelf = 'not-on-shelf';

    /** The form was for the captured piece of a game day that has ended. */
    case CapturedGone = 'captured-gone';

    /** The player bought today's captured piece already. One a game day. */
    case CapturedBought = 'captured-bought';

    /** The item needs a higher level than the player has. */
    case AboveLevel = 'above-level';

    /** Supplies carried and stashed together don't reach the price. */
    case CantAfford = 'cant-afford';

    /** The pack has no room for what the buy would put in it. */
    case PackFull = 'pack-full';

    /** The form was for an item that isn't in the pack now: worn, sold or left. */
    case NotInPack = 'not-in-pack';

    /** The sale would put more supplies in the player's hands than the game can store. */
    case TooMuch = 'too-much';

    /**
     * What the player reads.
     *
     * @param int $packSize How many items the pack holds.
     */
    public function message(int $packSize): string
    {
        return match ($this) {
            self::FightOpen => 'Finish your fight first.',
            self::EventOpen => 'Make your choice on patrol first.',
            self::RunOpen => 'Your boss run is still on. It ends in a win or a loss.',
            self::BossGear => 'Dutch doesn\'t buy boss gear. It stays with you.',
            self::ShopStale => 'That page was out of date: your supplies or gear had changed. Nothing was bought or sold. Here is the shop now.',
            self::NotOnShelf => 'That page was out of date: Dutch doesn\'t have that on the shelf now. Here is the shop now.',
            self::CapturedGone => 'That captured piece is gone. Dutch puts out a new one every day at 0400. Here is today\'s.',
            self::CapturedBought => 'You bought today\'s captured piece already. Dutch puts out a new one every day at 0400.',
            self::AboveLevel => 'Your level is too low for that.',
            self::CantAfford => 'Not enough supplies, carried and stashed together.',
            self::PackFull => sprintf('Your pack is full: %1$d of %1$d. Sell or leave something to make room.', $packSize),
            self::NotInPack => 'That page was out of date: that item isn\'t in your pack now. Nothing was sold. Here is the shop now.',
            self::TooMuch => sprintf('That would put more than %s supplies in your hands. Stash some first.', number_format(PlayerStates::MAX_SUPPLIES)),
        };
    }

    /**
     * A short reason, for under a button that can't be used.
     */
    public function note(): string
    {
        return match ($this) {
            self::FightOpen => 'Fight in progress',
            self::EventOpen => 'Choice waiting',
            self::RunOpen => 'Run in progress',
            self::BossGear => 'Not for sale',
            self::CapturedBought => 'Bought today',
            self::AboveLevel => 'Level too low',
            self::CantAfford => 'Not enough supplies',
            self::PackFull => 'Pack is full',
            default => 'Not now',
        };
    }

    /**
     * The list of Dutch's lines he answers with, from his dialogue file, or null when he has none
     * for it and the shop says it in plain words.
     */
    public function line(): ?string
    {
        return match ($this) {
            self::AboveLevel => 'level_locked',
            self::CantAfford => 'cant_afford',
            self::PackFull => 'pack_full',
            default => null,
        };
    }

    /**
     * True for a form that was out of date. The screen shows the shop as it stands now.
     */
    public function isStale(): bool
    {
        return in_array($this, [self::ShopStale, self::NotOnShelf, self::CapturedGone, self::NotInPack], true);
    }
}
