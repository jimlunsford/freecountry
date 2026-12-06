<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Shop;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Shop\ShopRules;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

/**
 * Dutch's prices from the shop section of config/balance.php: list prices, the captured piece's
 * multiple, what Dutch pays, and the mechanic's better trades both ways.
 */
final class ShopRulesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    /** Dutch's weapon and armor price at each tier, from the balance file. */
    private const TIERS = [1 => 100, 2 => 250, 3 => 600, 4 => 700, 5 => 850];

    public function testDutchsWeaponsAndArmorCostTheirTiersPrice(): void
    {
        $armory = self::armory();
        $shop = self::shop();

        foreach (self::TIERS as $tier => $price) {
            foreach ([Slot::Weapon, Slot::Armor] as $slot) {
                $item = $armory->dutch($slot, $tier);
                self::assertSame($price, $shop->listPrice($item), $item->id);
                self::assertSame($price, $shop->buyPrice($item, 0), $item->id);
            }
        }
    }

    public function testEachKitGradeHasItsOwnPrice(): void
    {
        $armory = self::armory();
        $shop = self::shop();

        foreach ([
            [KitKind::Scope, 1, 50], [KitKind::Scope, 2, 350], [KitKind::Scope, 3, 550],
            [KitKind::TraumaKit, 1, 50], [KitKind::TraumaKit, 2, 350], [KitKind::TraumaKit, 3, 550],
            [KitKind::Insert, 1, 200], [KitKind::Insert, 2, 450],
            [KitKind::Radio, 1, 50], [KitKind::Radio, 2, 350], [KitKind::Radio, 3, 550],
        ] as [$kind, $grade, $price]) {
            self::assertSame($price, $shop->buyPrice($armory->kit($kind, $grade), 0), sprintf('%s %d', $kind->value, $grade));
        }
    }

    public function testTheCapturedPieceCostsFourTimesDutchsPriceForItsSlotAndTier(): void
    {
        $armory = self::armory();
        $shop = self::shop();
        self::assertSame(4, $shop->capturedTimes);

        foreach (Faction::cases() as $faction) {
            foreach (self::TIERS as $tier => $price) {
                $weapon = $armory->drop($faction, Slot::Weapon, $tier);
                self::assertSame($price, $shop->listPrice($weapon), 'A drop lists at Dutch\'s price.');
                self::assertSame(4 * $price, $shop->buyPrice($weapon, 0), $weapon->id);
                self::assertSame(4 * $price, $shop->buyPrice($armory->drop($faction, Slot::Armor, $tier), 0));
            }
        }
    }

    public function testDutchPaysThirtyPercentOfAnItemsListPriceWhereverItCameFrom(): void
    {
        $armory = self::armory();
        $shop = self::shop();
        self::assertSame(30, $shop->sellPercent);

        self::assertSame(30, $shop->sellPrice($armory->dutch(Slot::Weapon, 1), 0));
        self::assertSame(75, $shop->sellPrice($armory->dutch(Slot::Armor, 2), 0));
        self::assertSame(255, $shop->sellPrice($armory->dutch(Slot::Weapon, 5), 0));
        self::assertSame(15, $shop->sellPrice($armory->kit(KitKind::Scope, 1), 0));
        self::assertSame(135, $shop->sellPrice($armory->kit(KitKind::Insert, 2), 0));
        self::assertSame(180, $shop->sellPrice($armory->drop(Faction::China, Slot::Weapon, 3), 0), 'A drop sells as Dutch\'s piece: never at the captured price.');
    }

    public function testTheMechanicPaysTenPercentLessAndGetsTenPercentMoreRoundedHalvesUp(): void
    {
        $armory = self::armory();
        $shop = self::shop();

        // 250 less 10% is 225. 50 less 10% is 45. 850 less 10% is 765.
        self::assertSame(225, $shop->buyPrice($armory->dutch(Slot::Weapon, 2), 10));
        self::assertSame(45, $shop->buyPrice($armory->kit(KitKind::Radio, 1), 10));
        self::assertSame(765, $shop->buyPrice($armory->dutch(Slot::Armor, 5), 10));
        // The captured piece: 4 times 600 is 2,400, less 10% is 2,160.
        self::assertSame(2160, $shop->buyPrice($armory->drop(Faction::Russia, Slot::Armor, 3), 10));

        // 30 more 10% is 33. 15 more 10% is 16.5, which rounds up to 17. 75 more 10% is 82.5: 83.
        self::assertSame(33, $shop->sellPrice($armory->dutch(Slot::Weapon, 1), 10));
        self::assertSame(17, $shop->sellPrice($armory->kit(KitKind::Scope, 1), 10));
        self::assertSame(83, $shop->sellPrice($armory->dutch(Slot::Armor, 2), 10));
    }

    public function testNoTradeEverPaysAMechanicMoreThanItCost(): void
    {
        $armory = self::armory();
        $shop = self::shop();

        foreach ($armory->items() as $item) {
            if ($item->isBoss()) {
                // Dutch doesn't sell boss gear or buy it (decision 64): Shop refuses it first.
                continue;
            }
            self::assertLessThan($shop->buyPrice($item, 10), $shop->sellPrice($item, 10), $item->id);
            self::assertGreaterThanOrEqual(1, $shop->sellPrice($item, 0), $item->id);
        }
    }

    public function testABadNumberStopsTheGameLoudly(): void
    {
        $gear = self::armory()->rules();
        $kit = ['scope' => [50, 350, 550], 'trauma-kit' => [50, 350, 550], 'insert' => [200, 450], 'radio' => [50, 350, 550]];
        $tiers = [
            ['weapon' => 100, 'armor' => 100],
            ['weapon' => 250, 'armor' => 250],
            ['weapon' => 600, 'armor' => 600],
            ['weapon' => 700, 'armor' => 700],
            ['weapon' => 850, 'armor' => 850],
        ];

        foreach ([
            'shop.tiers has 4 tiers. gear.tiers has 5' => fn () => new ShopRules(array_slice($tiers, 0, 4), $kit, 4, 30, $gear, 10),
            'shop.tiers.3.weapon is 200. It must be 250 to' => fn () => new ShopRules(array_replace($tiers, [2 => ['weapon' => 200, 'armor' => 600]]), $kit, 4, 30, $gear, 10),
            'shop.kit.insert has 1 prices. gear.kit.insert has 2 grades' => fn () => new ShopRules($tiers, ['insert' => [200]] + $kit, 4, 30, $gear, 10),
            'shop.kit.scope.2 is 40. It must be 50 to' => fn () => new ShopRules($tiers, ['scope' => [50, 40, 550]] + $kit, 4, 30, $gear, 10),
            'shop.captured_times is 0. It must be 1 to 100.' => fn () => new ShopRules($tiers, $kit, 0, 30, $gear, 10),
            'shop.sell_percent is 101. It must be 1 to 100.' => fn () => new ShopRules($tiers, $kit, 4, 101, $gear, 10),
            'shop.sell_percent of a price of 1 is less than 1 supply' => fn () => new ShopRules($tiers, ['radio' => [1, 350, 550]] + $kit, 4, 30, $gear, 10),
            // 90% of 100 is 90, and a mechanic gets 99: more than the 90 they pay.
            'Dutch would pay a mechanic 99 for an item he sells them for 90' => fn () => new ShopRules($tiers, $kit, 4, 90, $gear, 10),
        ] as $expected => $build) {
            try {
                $build();
                self::fail('Expected a refusal: ' . $expected);
            } catch (SettingsException $exception) {
                self::assertStringContainsString($expected, $exception->getMessage());
            }
        }
    }

    public function testTheBalanceFileListsEveryTierAndGradeInOrder(): void
    {
        $settings = Balance::load(self::ROOT . '/config/balance.php');
        $data = [];
        foreach (['backgrounds', 'shop'] as $section) {
            $data[$section] = $settings->array($section);
        }
        $data['shop']['tiers'] = [0 => ['weapon' => 100, 'armor' => 100]];

        $this->expectException(SettingsException::class);
        $this->expectExceptionMessage('shop.tiers must list its entries from 1, in order.');

        ShopRules::fromBalance(new Balance($data), self::armory()->rules());
    }

    private static function shop(): ShopRules
    {
        return ShopRules::fromBalance(Balance::load(self::ROOT . '/config/balance.php'), self::armory()->rules());
    }

    private static function armory(): Armory
    {
        return Armory::fromBalance(Balance::load(self::ROOT . '/config/balance.php'), Catalog::load(self::ROOT . '/config'));
    }
}
