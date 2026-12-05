<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Shop;

use FreeCountry\Controller\ShopController;
use FreeCountry\Game\Shop\ShopRefusal;
use PHPUnit\Framework\TestCase;

/**
 * Why Dutch turns a trade down, in the shop's words and in his.
 */
final class ShopRefusalTest extends TestCase
{
    public function testDutchAnswersALevelTooLowAShortPlayerAndAFullPackInHisOwnWords(): void
    {
        $lines = [];
        foreach (ShopRefusal::cases() as $refusal) {
            if ($refusal->line() !== null) {
                $lines[$refusal->value] = $refusal->line();
                self::assertContains($refusal->line(), ShopController::LINES, 'A list of his the shop reads.');
            }
        }

        self::assertSame(['above-level' => 'level_locked', 'cant-afford' => 'cant_afford', 'pack-full' => 'pack_full'], $lines);
    }

    public function testAnOutOfDateFormIsStaleAndTheRestAreRefusals(): void
    {
        $stale = array_values(array_filter(ShopRefusal::cases(), static fn (ShopRefusal $refusal): bool => $refusal->isStale()));

        self::assertSame([ShopRefusal::ShopStale, ShopRefusal::NotOnShelf, ShopRefusal::CapturedGone, ShopRefusal::NotInPack], $stale);
    }

    public function testEveryRefusalSaysWhyInPlainWords(): void
    {
        foreach (ShopRefusal::cases() as $refusal) {
            self::assertNotSame('', $refusal->message(10), $refusal->name);
            self::assertNotSame('', $refusal->note(), $refusal->name);
        }

        self::assertSame('Your pack is full: 10 of 10. Sell or leave something to make room.', ShopRefusal::PackFull->message(10));
        self::assertSame('That would put more than 4,294,967,295 supplies in your hands. Stash some first.', ShopRefusal::TooMuch->message(10));
        self::assertSame('Bought today', ShopRefusal::CapturedBought->note());
        self::assertSame('Not enough supplies', ShopRefusal::CantAfford->note());
    }
}
