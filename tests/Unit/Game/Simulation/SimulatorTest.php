<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Simulation;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\HealingRules;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\RandomDice;
use FreeCountry\Game\Simulation\DaySimulator;
use FreeCountry\Game\Simulation\FightSimulator;
use FreeCountry\Game\Simulation\PlayStyle;
use FreeCountry\Game\Simulation\Sittings;
use FreeCountry\Game\Simulation\Targets;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Phase 2 targets, held with fixed seeds and the numbers in config/balance.php. A change to
 * the balance file that moves the game off a target fails here. docs/decisions.md has the targets
 * and the margins.
 */
final class SimulatorTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    private const FIGHTS = 1000;

    private const DAYS = 5000;

    /**
     * @return array<string, array{int}>
     */
    public static function seeds(): array
    {
        return ['seed 1' => [1], 'seed 2' => [2]];
    }

    #[DataProvider('seeds')]
    public function testFightsAverageThreeToFiveRoundsAtEveryRisk(int $seed): void
    {
        $simulator = self::fights($seed);
        $enemies = $simulator->enemies(self::FIGHTS);

        foreach (Risk::cases() as $risk) {
            $check = Targets::rounds($simulator->risk($risk, $enemies));
            self::assertTrue($check->holds, $check->target . ': ' . $check->result);
        }
    }

    public function testQuietPaysHalfAndHuntDouble(): void
    {
        $simulator = self::fights(1);
        $check = Targets::pay($simulator->patrolRules(), $simulator->enemies(1));

        self::assertTrue($check->holds, $check->result);
        self::assertSame('Quiet 51%, Hunt 200%', $check->result, 'Half, with odd amounts rounded up.');
    }

    #[DataProvider('seeds')]
    public function testAFullHealCostsAboutTwoPatrolWins(int $seed): void
    {
        $simulator = self::fights($seed);
        $patrol = $simulator->risk(Risk::Patrol, $simulator->enemies(self::FIGHTS));
        $fullHeal = HealingRules::fromBalance(self::balance())->aidStationPrice(self::balance()->int('player.max_health'));

        $check = Targets::fullHeal($fullHeal, $patrol);
        self::assertTrue($check->holds, $check->result);
    }

    #[DataProvider('seeds')]
    public function testPlayingQuietAboutOneDayInTenEndsInALoss(int $seed): void
    {
        $check = Targets::daysLost(self::days($seed)->run(PlayStyle::Quiet, self::DAYS));

        self::assertNotNull($check);
        self::assertTrue($check->holds, $check->result);
    }

    #[DataProvider('seeds')]
    public function testOnPatrolAboutOneDayInFiveEndsInALoss(int $seed): void
    {
        $days = self::days($seed)->run(PlayStyle::Patrol, self::DAYS);
        $check = Targets::daysLost($days);

        self::assertNotNull($check);
        self::assertTrue($check->holds, $check->result);
        self::assertSame(self::DAYS, $days->days);
    }

    #[DataProvider('seeds')]
    public function testHuntingALotAboutEveryOtherDayEndsInALoss(int $seed): void
    {
        $check = Targets::daysLost(self::days($seed)->run(PlayStyle::Hunter, self::DAYS));

        self::assertNotNull($check);
        self::assertTrue($check->holds, $check->result);
    }

    public function testTheSameSeedGivesTheSameResults(): void
    {
        $first = self::days(5)->run(PlayStyle::Patrol, 200);
        $again = self::days(5)->run(PlayStyle::Patrol, 200);
        $other = self::days(6)->run(PlayStyle::Patrol, 200);

        self::assertEquals($first, $again);
        self::assertNotEquals($first, $other);

        $fights = self::fights(5)->enemies(50);
        self::assertEquals($fights, self::fights(5)->enemies(50));
    }

    public function testACarefulDayPlaysEveryPatrolUnlessAFightIsLost(): void
    {
        $days = self::days(1)->run(PlayStyle::Patrol, 500);

        $wonDays = $days->days - $days->daysLost;
        self::assertGreaterThanOrEqual(15 * $wonDays, $days->patrols, 'A day not lost plays all 15.');
        self::assertLessThanOrEqual(15 * $days->days, $days->patrols);
        self::assertGreaterThanOrEqual($days->patrols, $days->fights + $days->events, 'Each patrol is a fight or an event, and an event can turn into a fight.');
        self::assertLessThanOrEqual($days->patrols, $days->fights);
        self::assertSame($days->fights - $days->daysLost, $days->wins, 'A careful player never falls back, so every fight is won or lost.');
        self::assertGreaterThan(0, $days->heals);
        self::assertGreaterThan(0, $days->bandages);
    }

    public function testTheHunterHuntsMostPatrolsAndTakesAPatrolEveryFifth(): void
    {
        $risks = array_map(static fn (int $patrol): Risk => PlayStyle::Hunter->risk($patrol), range(1, 15));

        self::assertCount(12, array_filter($risks, static fn (Risk $risk): bool => $risk === Risk::Hunt));
        self::assertSame([Risk::Patrol, Risk::Patrol, Risk::Patrol], [$risks[4], $risks[9], $risks[14]]);
        self::assertSame(Risk::Patrol, PlayStyle::Patrol->risk(3));
        self::assertSame(Risk::Quiet, PlayStyle::Quiet->risk(3));
    }

    public function testTheTargetsUseOneSitting(): void
    {
        foreach (PlayStyle::cases() as $style) {
            self::assertNotNull(Targets::daysLost(self::days(1)->run($style, 10)), $style->label());
            self::assertNull(Targets::daysLost(self::days(1)->run($style, 10, Sittings::Two)), $style->label());
        }
    }

    public function testTwoSittingsStartTheSecondHalfwayThrough(): void
    {
        self::assertNull(Sittings::One->secondStartsAt(15));
        self::assertSame(9, Sittings::Two->secondStartsAt(15), 'Patrols 1 to 8, then 9 to 15.');
        self::assertSame(7, Sittings::Two->secondStartsAt(12), 'Patrols 1 to 6, then 7 to 12.');
    }

    public function testNaturalHealingBetweenTwoSittingsSavesSuppliesAtTheAidStation(): void
    {
        $one = self::days(1)->run(PlayStyle::Patrol, 1000);
        $two = self::days(1)->run(PlayStyle::Patrol, 1000, Sittings::Two);

        self::assertLessThan($one->healCost, $two->healCost);
        self::assertGreaterThan($one->stashGrowth, $two->stashGrowth);
        self::assertSame(Sittings::Two, $two->sittings);
    }

    /**
     * No supply appears or vanishes: what a player has at the end of any day is the starting
     * supplies, plus everything earned, less everything spent and lost. Days carry over, so this
     * checks every day of a run, not only the first.
     */
    public function testSuppliesAddUpFromDayToDay(): void
    {
        $starting = self::balance()->int('economy.starting_supplies');
        foreach (Sittings::cases() as $sittings) {
            foreach (PlayStyle::cases() as $style) {
                $carriedBefore = 0;
                for ($days = 1; $days <= 12; $days++) {
                    $run = self::days(3)->run($style, $days, $sittings);
                    $carried = $run->carriedAtEnd - $carriedBefore;
                    $carriedBefore = $run->carriedAtEnd;

                    self::assertSame(
                        $starting + $run->suppliesEarned - $run->healCost - $run->bandageCost - $run->suppliesLost,
                        $carried + $run->stashGrowth,
                        sprintf('%s, %s, after day %d.', $style->label(), $sittings->label(), $days),
                    );
                    self::assertGreaterThanOrEqual(0, $carried);
                    self::assertGreaterThanOrEqual(0, $run->stashGrowth, 'The stash started empty and never goes below 0.');
                }
            }
        }
    }

    public function testACarefulPlayerEndsEachDayCarryingTheBandageReserveAndALossTakesIt(): void
    {
        $simulator = self::days(1);
        $days = $simulator->run(PlayStyle::Patrol, 500);

        self::assertSame(DaySimulator::BANDAGE_RESERVE * self::balance()->int('combat.bandage_cost'), $simulator->reserve());
        self::assertSame($simulator->reserve() * ($days->days - $days->daysLost), $days->carriedAtEnd, 'The reserve on a day won, nothing on a day lost.');
        self::assertGreaterThan(0, $days->stashGrowth);
        self::assertGreaterThan(0, $days->suppliesLost);
    }

    private static function fights(int $seed): FightSimulator
    {
        return FightSimulator::fromBalance(self::balance(), Catalog::load(self::ROOT . '/config'), RandomDice::seeded($seed));
    }

    private static function days(int $seed): DaySimulator
    {
        return DaySimulator::fromBalance(self::balance(), Catalog::load(self::ROOT . '/config'), RandomDice::seeded($seed));
    }

    private static function balance(): Balance
    {
        return Balance::load(self::ROOT . '/config/balance.php');
    }
}
