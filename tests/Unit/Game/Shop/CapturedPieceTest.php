<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Shop;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Shop\CapturedPiece;
use PHPUnit\Framework\TestCase;

/**
 * Dutch's captured piece: one side's weapon or armor a game day, picked from the day itself.
 */
final class CapturedPieceTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    public function testTheDayAloneDecidesSoEveryPlayerAndEveryReloadFindsTheSamePiece(): void
    {
        self::assertSame(CapturedPiece::pick('2026-12-05'), CapturedPiece::pick('2026-12-05'));
        self::assertSame(
            CapturedPiece::item(self::armory(), '2026-12-05', 3)->id,
            CapturedPiece::item(self::armory(), '2026-12-05', 3)->id,
        );
    }

    public function testEachPlayerSeesItAtTheirOwnTierWithTheSameSideAndSlot(): void
    {
        $armory = self::armory();
        [$faction, $slot] = CapturedPiece::pick('2026-12-05');

        foreach (range(1, 5) as $tier) {
            $item = CapturedPiece::item($armory, '2026-12-05', $tier);
            self::assertSame([$faction, $slot, $tier], [$item->faction, $item->slot, $item->tier]);
            self::assertTrue($item->isDrop(), 'Drop quality.');
        }
    }

    public function testANewDayBringsANewPickAndEverySideAndBothSlotsComeUp(): void
    {
        $sides = [];
        $slots = [];
        $changes = 0;
        $before = null;
        $day = new \DateTimeImmutable('2026-12-01');
        foreach (range(1, 360) as $count) {
            $pick = CapturedPiece::pick($day->format('Y-m-d'));
            $sides[$pick[0]->value] = ($sides[$pick[0]->value] ?? 0) + 1;
            $slots[$pick[1]->value] = ($slots[$pick[1]->value] ?? 0) + 1;
            $changes += $pick === $before ? 0 : 1;
            $before = $pick;
            $day = $day->modify('+1 day');
        }

        self::assertCount(count(Faction::cases()), $sides, 'Every side comes up.');
        foreach ($sides as $side => $days) {
            // 60 days each on average. Even odds keep each side well inside 30 to 90 in a year.
            self::assertGreaterThan(30, $days, $side);
            self::assertLessThan(90, $days, $side);
        }
        // 180 days each on average.
        self::assertGreaterThan(120, $slots[Slot::Weapon->value] ?? 0);
        self::assertGreaterThan(120, $slots[Slot::Armor->value] ?? 0);
        self::assertGreaterThan(250, $changes, 'Most days bring a different piece.');
    }

    private static function armory(): Armory
    {
        return Armory::fromBalance(Balance::load(self::ROOT . '/config/balance.php'), Catalog::load(self::ROOT . '/config'));
    }
}
