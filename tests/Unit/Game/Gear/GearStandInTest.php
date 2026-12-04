<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Gear;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Gear\GearStandIn;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Game\Levels;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

/**
 * The gear stand-in: until real gear, every player wears Dutch's tier for their level.
 */
final class GearStandInTest extends TestCase
{
    private const BALANCE = __DIR__ . '/../../../../config/balance.php';

    public function testDutchHasANewTierEveryTwoLevels(): void
    {
        $gear = self::gear();

        self::assertSame(5, $gear->tiers());
        foreach ([1 => 1, 2 => 1, 3 => 2, 4 => 2, 5 => 3, 6 => 3, 7 => 4, 8 => 4, 9 => 5, 10 => 5] as $level => $tier) {
            self::assertSame($tier, $gear->tier($level), 'Level ' . $level);
            self::assertSame($tier, $gear->loadout($level)->tier, 'Level ' . $level);
        }
        self::assertSame([1, 3, 5, 7, 9], array_map($gear->level(...), [1, 2, 3, 4, 5]));
    }

    public function testEachTierAddsAttackAndDefenseAndTier5MatchesTheLevels(): void
    {
        $gear = self::gear();
        $balance = Balance::load(self::BALANCE);

        $one = $gear->loadout(1);
        self::assertSame([7, 3], [$one->attack, $one->defense], 'Tier 1 brings a level 1 player to Phase 2\'s 12 and 6.');
        self::assertSame(12, $balance->int('player.attack') + $one->attack);
        self::assertSame(6, $balance->int('player.defense') + $one->defense);

        $five = $gear->tierLoadout(5);
        $levels = Levels::fromBalance($balance)->growth(10);
        self::assertSame($levels->attack + $levels->defense, $five->attack + $five->defense, 'The best gear matters about as much as level.');
    }

    public function testNoGearIsTier0(): void
    {
        $none = self::gear()->tierLoadout(0);

        self::assertEquals(Loadout::none(), $none);
        self::assertSame([0, 0, 0], [$none->tier, $none->attack, $none->defense]);
    }

    public function testATierOutsideTheBudgetIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Tier must be 1 to 5.');

        self::gear()->tierLoadout(6);
    }

    public function testEveryBadNumberIsNamed(): void
    {
        try {
            new GearStandIn([
                ['level' => 2, 'attack' => 5, 'defense' => -1],
                ['level' => 2, 'attack' => 4, 'defense' => 1001],
            ]);
            self::fail('Bad numbers must be refused.');
        } catch (SettingsException $exception) {
            $message = $exception->getMessage();
        }

        foreach ([
            "The gear numbers in the balance file don't work:",
            'gear.tiers.1.level must be 1: every player wears tier 1 from the start.',
            'gear.tiers.1.defense is -1. It must be 0 to 1000.',
            'gear.tiers.2.level must be above the tier before.',
            'gear.tiers.2.attack must not be below the tier before.',
            'gear.tiers.2.defense is 1001. It must be 0 to 1000.',
        ] as $expected) {
            self::assertStringContainsString($expected, $message);
        }
    }

    public function testABudgetNeedsATier(): void
    {
        $this->expectException(SettingsException::class);
        $this->expectExceptionMessage('gear.tiers needs at least one tier.');

        new GearStandIn([]);
    }

    private static function gear(): GearStandIn
    {
        return GearStandIn::fromBalance(Balance::load(self::BALANCE));
    }
}
