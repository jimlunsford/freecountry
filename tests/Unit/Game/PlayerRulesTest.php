<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Game\Growth;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Game\PlayerState;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

/**
 * A player's numbers at each level, with the gear stand-in and the background bonuses, from
 * config/balance.php.
 */
final class PlayerRulesTest extends TestCase
{
    private const BALANCE = __DIR__ . '/../../../config/balance.php';

    public function testALevel1PlayerWithTier1GearHasPhase2sNumbers(): void
    {
        $stats = self::rules()->stats(1, null);

        self::assertSame([1, 100, 12, 6], [$stats->level, $stats->maxHealth, $stats->attack, $stats->defense]);
        self::assertSame(1, $stats->loadout?->tier);
        self::assertSame([0, 100], [$stats->mark, $stats->nextMark]);
    }

    public function testEachLevelAddsItsGrowthAndTheStandInsTier(): void
    {
        $rules = self::rules();

        // Level 4: three levels add 30 health, 3 Attack and 3 Defense. Tier 2 came in at level 3.
        $four = $rules->stats(4, null);
        self::assertSame([130, 5 + 3 + 8, 3 + 3 + 4], [$four->maxHealth, $four->attack, $four->defense]);
        self::assertSame(2, $four->loadout?->tier);
        self::assertSame([1000, 1600], [$four->mark, $four->nextMark]);

        // Level 10: nine levels add 90, 9 and 9. Tier 5 adds 11 and 7, about what the levels add.
        $ten = $rules->stats(10, null);
        self::assertSame([190, 5 + 9 + 11, 3 + 9 + 7], [$ten->maxHealth, $ten->attack, $ten->defense]);
        self::assertSame(5, $ten->loadout?->tier);
        self::assertSame([4800, null], [$ten->mark, $ten->nextMark], 'No next mark at the top level.');
    }

    public function testLevelsOutsideTheRangeAreKeptToIt(): void
    {
        $rules = self::rules();

        self::assertSame(1, $rules->stats(0, null)->level);
        self::assertSame(10, $rules->stats(11, null)->level);
        self::assertSame(190, $rules->stats(11, null)->maxHealth);
    }

    public function testWhatAPlayerWearsReplacesTheStandIn(): void
    {
        $rules = self::rules();

        $bare = $rules->stats(5, null, Loadout::none());
        self::assertSame([140, 9, 7], [$bare->maxHealth, $bare->attack, $bare->defense], 'No gear: the base and the levels.');
        $worn = $rules->stats(5, null, new Loadout(5, 11, 7));
        self::assertSame([20, 14], [$worn->attack, $worn->defense]);
    }

    public function testAFarmerHasALittleMoreFullHealthAtEveryLevel(): void
    {
        $rules = self::rules();

        // farmer.health_percent 2: 102 at level 1, 193.8 rounded to 194 at level 10.
        self::assertSame(102, $rules->stats(1, Background::Farmer)->maxHealth);
        self::assertSame(194, $rules->stats(10, Background::Farmer)->maxHealth);
        foreach (Background::cases() as $background) {
            if ($background !== Background::Farmer) {
                self::assertSame(100, $rules->stats(1, $background)->maxHealth, $background->value);
            }
        }
    }

    public function testTheFightBonusesRideOnTheStats(): void
    {
        $rules = self::rules();

        $veteran = $rules->stats(1, Background::Veteran);
        self::assertSame([2, 0], [$veteran->damagePercent, $veteran->damageTakenPercent]);
        $firefighter = $rules->stats(1, Background::Firefighter);
        self::assertSame([0, 2], [$firefighter->damagePercent, $firefighter->damageTakenPercent]);
        $fighter = $firefighter->fighter(80, 20);
        self::assertSame([80, 100, 20, 12, 6, 1, 0, 2], [
            $fighter->health,
            $fighter->maxHealth,
            $fighter->supplies,
            $fighter->attack,
            $fighter->defense,
            $fighter->level,
            $fighter->damagePercent,
            $fighter->damageTakenPercent,
        ]);
    }

    public function testWhatALevelUpAddsIsTheLevelsGrowthWithoutGear(): void
    {
        $rules = self::rules();

        self::assertEquals(new Growth(10, 1, 1), $rules->gained(1, 2, null));
        self::assertEquals(new Growth(10, 1, 1), $rules->gained(2, 3, null), "Tier 2 comes in at level 3, but gear isn't part of it.");
        self::assertEquals(new Growth(20, 2, 2), $rules->gained(1, 3, null), 'Two levels at once.');
        self::assertEquals(new Growth(10, 1, 1), $rules->gained(1, 2, Background::Farmer), '102 to 112.2, rounded to 112.');
    }

    public function testAPlayersXpTowardTheNextLevel(): void
    {
        $rules = self::rules();

        $state = self::state($rules, 2, 250);
        self::assertFalse($state->isTopLevel());
        self::assertSame(150, $state->xpIntoLevel(), '250 XP is 150 past the mark for level 2 at 100.');
        self::assertSame(300, $state->xpForLevel(), 'Level 3 is at 400.');
        self::assertSame(150, $state->xpToNextLevel());

        $top = self::state($rules, 10, 6000);
        self::assertTrue($top->isTopLevel());
        self::assertSame(1200, $top->xpIntoLevel(), 'XP keeps counting past the top mark.');
        self::assertSame(0, $top->xpForLevel());
        self::assertSame(0, $top->xpToNextLevel());
    }

    public function testEveryBadNumberIsNamed(): void
    {
        $real = self::rules();

        try {
            new PlayerRules(0, 0, -1, $real->levels(), $real->gear(), $real->bonuses());
            self::fail('Bad numbers must be refused.');
        } catch (SettingsException $exception) {
            $message = $exception->getMessage();
        }

        foreach ([
            'player.max_health is 0. It must be 1 to 10000.',
            'player.attack is 0. It must be 1 to 10000.',
            'player.defense is -1. It must be 0 to 10000.',
        ] as $expected) {
            self::assertStringContainsString($expected, $message);
        }
    }

    private static function state(PlayerRules $rules, int $level, int $xp): PlayerState
    {
        $stats = $rules->stats($level, null);

        return new PlayerState(1, '2026-12-04', 0, $stats, $stats->maxHealth, 0, 15, 15, false, $xp);
    }

    private static function rules(): PlayerRules
    {
        return PlayerRules::fromBalance(Balance::load(self::BALANCE));
    }
}
