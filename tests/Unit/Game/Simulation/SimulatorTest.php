<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Simulation;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Enemy;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\GearRules;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\HealingRules;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\RandomDice;
use FreeCountry\Game\Shop\ShopRules;
use FreeCountry\Game\Simulation\CareerResults;
use FreeCountry\Game\Simulation\CareerSimulator;
use FreeCountry\Game\Simulation\CarefulGear;
use FreeCountry\Game\Simulation\DayResults;
use FreeCountry\Game\Simulation\DaySimulator;
use FreeCountry\Game\Simulation\FightSimulator;
use FreeCountry\Game\Simulation\PlayStyle;
use FreeCountry\Game\Simulation\RunPlay;
use FreeCountry\Game\Simulation\RunSimulator;
use FreeCountry\Game\Simulation\Sittings;
use FreeCountry\Game\Simulation\TargetCheck;
use FreeCountry\Game\Simulation\Targets;
use FreeCountry\Game\Story\BossRules;
use FreeCountry\Game\Story\StoryRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Phase 2, Phase 3 and Phase 4 targets, held with fixed seeds and the numbers in
 * config/balance.php. A change to the balance file that moves the game off a target fails here.
 * docs/decisions.md has the targets and the margins.
 */
final class SimulatorTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    private const FIGHTS = 1000;

    private const DAYS = 5000;

    /** Days at each level from 2 to 10, and for each background at each of its levels. */
    private const LEVEL_DAYS = 1500;

    private const BACKGROUND_DAYS = 1000;

    /** Careers per player, as many as bin/simulate plays, so the run pace checked here is the one it reports. */
    private const CAREERS = 200;

    /** Runs of each boss run per player, and days before and after City Hall, as bin/simulate plays them. */
    private const RUNS = 2000;

    private const FREED_DAYS = 3000;

    /**
     * The careers each test reads, played once: keyed 1 with drops and 0 without, then by play style.
     *
     * @var array<int, array<string, CareerResults>>
     */
    private static array $careers = [];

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

    public function testFightsAverageThreeToFiveRoundsAtEveryLevel(): void
    {
        $simulator = self::fights(1);
        foreach (range(2, 10) as $level) {
            $enemies = $simulator->enemies(300, $level);
            foreach (Risk::cases() as $risk) {
                $check = Targets::rounds($simulator->risk($risk, $enemies), $level);
                self::assertTrue($check->holds, $check->target . ': ' . $check->result);
            }
        }
    }

    public function testQuietPaysThreeQuartersOfTheSuppliesAndHuntDouble(): void
    {
        $simulator = self::fights(1);
        $check = Targets::pay($simulator->patrolRules(), $simulator->enemies(1));

        self::assertTrue($check->holds, $check->result);
        self::assertSame('Quiet 76%, Hunt 200%', $check->result, 'Three quarters, each win to the nearest whole supply.');
    }

    #[DataProvider('seeds')]
    public function testAFullHealCostsAboutTwoPatrolWinsAtEveryLevel(int $seed): void
    {
        $simulator = self::fights($seed);
        $healing = HealingRules::fromBalance(self::balance());
        foreach ([1, 5, 10] as $level) {
            $patrol = $simulator->risk(Risk::Patrol, $simulator->enemies(self::FIGHTS, $level));
            $maxHealth = $simulator->players()->maxHealth($level, null);

            $check = Targets::fullHeal($healing->aidStationPrice($maxHealth, $maxHealth), $patrol, $level);
            self::assertTrue($check->holds, $check->target . ': ' . $check->result);
        }
    }

    /**
     * Level 1 is Phase 2's game, held by the tests above. Above it, the level window, and no level
     * harder than level 1 beyond the sampling margin.
     */
    public function testTheDaysLostTargetsHoldAtEveryLevelWearingTheTierForIt(): void
    {
        foreach (PlayStyle::cases() as $style) {
            $byLevel = [];
            foreach (range(1, 10) as $level) {
                $days = self::days(1)->run($style, self::LEVEL_DAYS, Sittings::One, $level);
                $byLevel[$level] = $days;
                self::assertSame($level, $days->level);
                self::assertSame(self::days(1)->armory()->rules()->tier($level), $days->tier);
                if ($level === 1) {
                    continue;
                }

                $check = Targets::daysLost($days);
                self::assertNotNull($check);
                self::assertTrue($check->holds, $check->target . ': ' . $check->result);
                self::assertGreaterThan(0, $days->covers, "Level {$level}: the careful player takes cover now and then.");
            }

            $check = Targets::noHarderThanLevelOne($style, $byLevel);
            self::assertTrue($check->holds, $check->target . ': ' . $check->result);
        }
    }

    public function testThePlayerPullsALittleAheadAsLevelsClimb(): void
    {
        foreach (PlayStyle::cases() as $style) {
            $first = self::days(4)->run($style, self::LEVEL_DAYS)->lossRate();
            $top = self::days(4)->run($style, self::LEVEL_DAYS, Sittings::One, 10)->lossRate();

            self::assertLessThan($first, $top, $style->label() . ': level 10 is a little easier than level 1.');
            self::assertGreaterThan($first * 0.6, $top, $style->label() . ': but only a little.');
        }
    }

    /**
     * The careful player of decision 44 buys every piece from Dutch and finds no drops: the pace,
     * the drop pace and Dutch's prices, on every risk, with Harlan's drops and the board's pay paid.
     * The story pace of decision 54: each set from the second is found before its level in nearly
     * every career. The boss runs: each boss about 2 days of trying, and Columbus freed in about a
     * month on Patrol, two on Quiet and half Patrol's time on Hunt. And the safehouse board of
     * decisions 52, 53, 60 and 61, played without a second wind: each job done on 85% of its days and
     * the whole board on 70%, but what is out of reach, and a small pay.
     */
    public function testTheCareerPaceThePricePaceTheStoryPaceAndTheBoardHoldOnEveryRisk(): void
    {
        $careers = self::careers(false);
        $board = BoardRules::fromBalance(self::balance(), self::catalog()->story());
        foreach (Targets::board($careers, $board->windEvery) as $check) {
            self::assertFalse($check->missed(), $check->target . ': ' . $check->result);
        }
        // Out of reach means at any count, so each such job asks for 1, the least a job can ask.
        foreach (PlayStyle::cases() as $style) {
            foreach (Targets::boardOutOfReach($style) as $job) {
                self::assertSame(1, $board->count($job), $job . ' asks for 1.');
            }
        }

        foreach ([
            ...Targets::career($careers),
            ...Targets::prices($careers, self::shop(), self::armory()),
            ...Targets::drops($careers, GearRules::fromBalance(self::balance())->tiers()),
            ...Targets::story($careers),
            ...Targets::runPace($careers),
        ] as $check) {
            self::assertTrue($check->holds, $check->target . ': ' . $check->result);
        }
        $story = StoryRules::fromBalance(self::balance(), self::catalog()->story());
        $drops = array_sum(array_map($story->drop(...), range(1, $story->briefingCount())));
        foreach ($careers as $career) {
            $pace = $career->story;
            self::assertNotNull($pace);
            self::assertSame(self::CAREERS, $pace->setsDone[5] ?? 0, $career->style->label() . ' finds every set in every career.');
            self::assertEqualsWithDelta($drops, $pace->drops, 1e-9, $career->style->label() . ' is paid every briefing\'s drop.');
            for ($step = 2; $step <= 5; $step++) {
                self::assertGreaterThan($pace->setDay[$step - 1] ?? INF, $pace->setDay[$step] ?? 0.0, 'Sets come in order.');
            }

            self::assertTrue($career->allReached(10), $career->style->label() . ' reaches level 10 in every career.');
            for ($level = 3; $level <= 10; $level++) {
                self::assertGreaterThan($career->day($level - 1), $career->day($level), 'Levels come in order.');
            }
            self::assertSame(0.0, $career->dropsWorn + $career->dropsSold, 'No drops in these careers.');
            // Every new tier's weapon and armor, and every kit level's best kit, worn by the end.
            // Tier 1 is worn from the start.
            self::assertCount(4, array_filter($career->weaponDay, static fn (float $day): bool => is_finite($day)));
            self::assertCount(4, array_filter($career->armorDay, static fn (float $day): bool => is_finite($day)));
            self::assertCount(5, array_filter($career->kitLag, static fn (float $lag): bool => is_finite($lag)));

            // Every day has a board, each job is up about a day in four, and the jobs pay.
            $results = $career->board;
            self::assertNotNull($results);
            self::assertSame(array_keys($board->jobs()), array_keys($results->onBoard));
            $days = array_sum($results->onBoard) / $board->boardSize;
            foreach ($results->onBoard as $job => $up) {
                self::assertEqualsWithDelta($board->boardSize / count($board->jobs()), $up / $days, 0.03, $job);
            }
            self::assertGreaterThan(0.0, $results->payPerDay);
            // When a job asks for a move, the careful player makes it once to finish it.
            foreach (['aimed-shot', 'steady-shot', 'no-bandage'] as $job) {
                self::assertGreaterThan(0.98, $results->rate($job), $career->style->label() . ': ' . $job);
            }
        }
    }

    /**
     * The boss runs of decisions 48 and 66, played whole as bin/simulate plays them: each won 40% to
     * 60% of the time by a careful player at the boss's level, with no background and with each. The
     * strike matters, so ignoring the warnings wins clearly fewer runs, and a level under wins less.
     */
    public function testEachBossRunIsWonAboutHalfTheTimeWithNoBackgroundAndWithEach(): void
    {
        $simulator = static fn (): RunSimulator => RunSimulator::fromBalance(self::balance(), self::catalog(), RandomDice::seeded(1));
        $byRun = [];
        $ignores = [];
        foreach ($simulator()->runs() as $run) {
            $careful = $simulator()->many($run, self::RUNS);
            $byRun[$run->id] = [$careful];
            foreach (Background::cases() as $background) {
                $byRun[$run->id][] = $simulator()->many($run, self::RUNS, $background);
            }
            self::assertSame(0.0, $careful->lostRate(0), $run->id . ': the first guard is no wall.');
            self::assertGreaterThan($careful->lostRate(1), $careful->lostRate(2), $run->id . ': the boss, not the guards, ends most runs.');
            self::assertLessThan($careful->winRate() - 0.03, $simulator()->many($run, self::RUNS, null, -1)->winRate(), $run->id . ': a level under wins less.');
            if (RunPlay::IgnoresWarnings->meets($run->signature)) {
                $ignores[$run->id] = $simulator()->many($run, self::RUNS, null, 0, RunPlay::IgnoresWarnings);
            }
        }

        self::assertSame([Targets::HARD_HITTER_RUN], array_keys($ignores), 'The boss that warns.');
        $checks = [...Targets::runs($byRun), ...Targets::warnings($byRun, $ignores)];
        self::assertCount(3, $checks);
        foreach ($checks as $check) {
            self::assertTrue($check->holds, $check->target . ': ' . $check->result);
        }
    }

    /**
     * Decision 66: each boss has numbers of its own. bakalar-boss hits harder than either of its
     * guards at level 8, city-hall-boss has more health than any other enemy in Columbus and hits
     * softer than either of its guards at level 10, and no two bosses share a number.
     */
    public function testEachBossHasNumbersOfItsOwn(): void
    {
        $level = PlayerRules::fromBalance(self::balance())->levels()->maxLevel;
        $checks = self::bossChecks(self::balance(), $level);
        self::assertSame(['Boss numbers, bakalar-boss Attack', 'Boss numbers, city-hall-boss health', 'Boss numbers, city-hall-boss Attack', 'Boss numbers, each its own'], array_map(static fn (TargetCheck $check): string => $check->target, $checks));
        foreach ($checks as $check) {
            self::assertTrue($check->holds, $check->target . ': ' . $check->result);
        }

        $holds = static fn (Balance $balance): array => array_map(static fn (TargetCheck $check): bool => $check->holds, self::bossChecks($balance, $level));

        // The numbers both bosses shared before miss three of the four. Its Attack of 30 was already
        // under city-hall-boss's guards'.
        $shared = ['health' => 90, 'attack' => 30, 'defense' => 6];
        self::assertSame([false, false, true, false], $holds(self::withBosses(['bakalar-boss' => $shared, 'city-hall-boss' => $shared])));

        // Equal is neither higher nor lower: the strongest guard's Attack, grown to level 8, the
        // weakest guard's at level 10 and the run's share, and the most health of any enemy at level 10.
        $combat = CombatRules::fromBalance(self::balance());
        $story = StoryRules::fromBalance(self::balance(), self::catalog()->story());
        $runs = self::catalog()->story()->runs;
        $share = BossRules::fromBalance(self::balance(), self::catalog()->story())->guardPercent($runs['city-hall']);
        $attacks = static fn (string $run, int $percent): array => array_map(static fn (string $id): int => $combat->enemy(self::catalog()->enemy($id)->role, $story->runLevel($runs[$run]))->share($percent)->attack, $runs[$run]->guards);
        $strongest = $attacks('bakalar', 100);
        $weakest = $attacks('city-hall', $share);
        self::assertNotEmpty($strongest);
        self::assertNotEmpty($weakest);
        $most = max(array_map(static fn (Enemy $enemy): int => $combat->enemy($enemy->role, $level)->health, self::catalog()->enemies()));
        self::assertSame([false, false, false, true], $holds(self::withBosses([
            'bakalar-boss' => ['attack' => max($strongest)],
            'city-hall-boss' => ['attack' => min($weakest), 'health' => $most],
        ])));
        self::assertSame([true, true, true, true], $holds(self::withBosses([
            'bakalar-boss' => ['attack' => max($strongest) + 1],
            'city-hall-boss' => ['attack' => min($weakest) - 1, 'health' => $most + 1],
        ])), 'One over or under is enough.');
    }

    /**
     * Freed Columbus (decisions 63 and 65), as bin/simulate plays it: at the top level, against
     * holdouts and in both pieces of boss gear, a careful player loses clearly fewer days than before
     * City Hall, and a day's XP and supplies land within 10% of a day before, on every risk.
     */
    public function testInFreedColumbusADayEarnsAboutWhatItDidBeforeWithFarFewerDaysLost(): void
    {
        $runs = RunSimulator::fromBalance(self::balance(), self::catalog(), RandomDice::seeded(1));
        $all = $runs->runs();
        $last = $all[count($all) - 1];
        $level = PlayerRules::fromBalance(self::balance())->levels()->maxLevel;
        $before = $runs->loadout($last, $level);
        $after = $before->with(self::armory()->find($last->gear) ?? self::fail('The last run has no boss gear.'));

        $was = [];
        $now = [];
        foreach (PlayStyle::cases() as $style) {
            $was[$style->value] = self::days(1)->run($style, self::FREED_DAYS, Sittings::One, $level, null, $before);
            $now[$style->value] = self::days(1)->run($style, self::FREED_DAYS, Sittings::One, $level, null, $after, true);
        }
        foreach (Targets::holdouts($was, $now) as $check) {
            self::assertTrue($check->holds, $check->target . ': ' . $check->result);
        }
    }

    public function testDropsTakeThePlaceOfPurchasesAndSellForSupplies(): void
    {
        $bought = self::careers(false)[PlayStyle::Hunter->value];
        $found = self::careers(true)[PlayStyle::Hunter->value];

        self::assertGreaterThan(0, $found->dropsWorn, 'A hunter wears drops.');
        self::assertGreaterThan(0, $found->dropsSold, 'And sells the ones they don\'t wear.');
        self::assertLessThan($bought->bought, $found->bought, 'A worn drop is a piece not bought.');
        self::assertLessThan($bought->spent, $found->spent);
        self::assertGreaterThan($bought->sold, $found->sold);
    }

    public function testNoBackgroundIsTheObviousPick(): void
    {
        foreach (PlayStyle::cases() as $style) {
            $results = [];
            foreach (Background::cases() as $background) {
                $results[] = DayResults::combine([
                    self::days(1)->run($style, self::BACKGROUND_DAYS, Sittings::One, 1, $background),
                    self::days(1)->run($style, self::BACKGROUND_DAYS, Sittings::One, 10, $background),
                ]);
            }

            foreach (Targets::backgrounds($style, $results) as $check) {
                self::assertTrue($check->holds, $check->target . ': ' . $check->result);
            }
        }
    }

    public function testEachBackgroundsBonusShowsWhereTheGameCountsIt(): void
    {
        $run = static fn (?Background $background): DayResults => self::days(2)->run(PlayStyle::Patrol, 600, Sittings::One, 5, $background);
        $none = $run(null);

        self::assertEquals($none->lossRate(), $run(Background::Mechanic)->lossRate(), 'The mechanic trades with Dutch, which no day plays.');
        $nurse = $run(Background::Nurse);
        self::assertSame($none->daysLost, $nurse->daysLost, 'Heals cost the nurse less, and change nothing else.');
        self::assertLessThan($none->healCost, $nurse->healCost);
        $hunter = $run(Background::Hunter);
        self::assertGreaterThan($none->suppliesEarned, $hunter->suppliesEarned);
        self::assertSame($none->xp, $hunter->xp);
        $cop = $run(Background::Cop);
        $share = self::balance()->int('backgrounds.cop.first_move_percent') / 100;
        self::assertEqualsWithDelta($share, $cop->firstMoves / $cop->fights, 0.02, 'The cop moves first in their share of fights.');
        self::assertSame(0, $none->firstMoves);
        // The veteran's, farmer's and firefighter's edges are a couple of points of days lost, less
        // than the noise of a short run. CombatTest and PlayerRulesTest hold each one exactly.
    }

    public function testADropAndEveryKitCutDaysLost(): void
    {
        $armory = self::armory();
        $dutch = $armory->dutchLoadout(5);
        $run = static fn (Loadout $loadout): DayResults => self::days(1)->run(PlayStyle::Patrol, 1000, Sittings::One, 5, null, $loadout);
        $base = $run($dutch)->lossRate();

        $drops = $dutch->with($armory->drop(Faction::Russia, Slot::Weapon, 3))->with($armory->drop(Faction::Russia, Slot::Armor, 3));
        self::assertLessThan($base - 0.04, $run($drops)->lossRate(), 'A drop weapon and armor.');
        self::assertLessThan($base - 0.02, $run($dutch->with($armory->kit(KitKind::Scope, 2)))->lossRate(), 'A scope 2: the player aims.');
        self::assertLessThan($base - 0.02, $run($dutch->with($armory->kit(KitKind::TraumaKit, 2)))->lossRate(), 'A trauma kit 2.');
        self::assertLessThan($base - 0.02, $run($dutch->with($armory->kit(KitKind::Insert, 1)))->lossRate(), 'An insert: Defense in every round.');

        $radio = $run($dutch->with($armory->kit(KitKind::Radio, 2)));
        self::assertLessThan($run($dutch)->xp, $radio->xp, 'A radio turns fights into events: less XP.');
    }

    /**
     * Decision 46: the careful player takes cover when their fight plan says it pays. At level 1 it
     * cuts the days they lose, and they take cover about twice as often under half health as at
     * half health or more. The every-level test checks they take cover at every level.
     */
    public function testTheCarefulPlayerTakesCoverWhenItPays(): void
    {
        // At least 1 point saved on Patrol and 2 hunting.
        foreach ([[PlayStyle::Patrol, 0.01], [PlayStyle::Hunter, 0.02]] as [$style, $saved]) {
            $with = self::days(1)->run($style, self::DAYS);
            $without = self::days(1)->withoutCover()->run($style, self::DAYS);

            self::assertSame(0, $without->covers, 'Without cover, never.');
            self::assertLessThan($without->lossRate() - $saved, $with->lossRate(), $style->label() . ': cover cuts days lost.');
        }

        foreach (PlayStyle::cases() as $style) {
            $days = self::days(1)->run($style, self::LEVEL_DAYS);

            self::assertGreaterThan(1.5 * $days->coverRate(false), $days->coverRate(true), $style->label() . ': cover pays when hurt.');
            self::assertGreaterThan(0.0, $days->coverRate(false), $style->label() . ': and now and then before.');
        }
    }

    public function testTheDaySimulatorWearsTheCarefulPlayersGear(): void
    {
        $armory = self::armory();
        foreach ([1 => 'red-dot-sight', 3 => 'steel-insert', 5 => 'hunting-scope', 7 => 'ceramic-insert', 10 => 'combat-optic'] as $level => $kit) {
            $loadout = CarefulGear::loadout($armory, $level);
            self::assertSame($kit, $loadout->kit?->id, "Level {$level}");
            self::assertSame($armory->dutchLoadout($level)->weapon, $loadout->weapon);
        }

        $careful = self::days(3)->run(PlayStyle::Patrol, 500, Sittings::One, 5);
        $same = self::days(3)->run(PlayStyle::Patrol, 500, Sittings::One, 5, null, CarefulGear::loadout($armory, 5));
        self::assertSame($careful->lossRate(), $same->lossRate(), 'With no loadout given, the careful player\'s.');
    }

    public function testWithNoGearAPlayerLosesFarMoreDays(): void
    {
        $geared = self::days(1)->run(PlayStyle::Patrol, 300, Sittings::One, 5);
        $bare = self::days(1)->run(PlayStyle::Patrol, 300, Sittings::One, 5, null, Loadout::none());

        self::assertSame(0, $bare->tier);
        self::assertGreaterThan(2 * $geared->lossRate(), $bare->lossRate());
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
        return FightSimulator::fromBalance(self::balance(), self::catalog(), RandomDice::seeded($seed));
    }

    private static function days(int $seed): DaySimulator
    {
        return DaySimulator::fromBalance(self::balance(), self::catalog(), RandomDice::seeded($seed));
    }

    /**
     * Careers on every risk, seed 1, with drops or without. Each set is played once and kept for the
     * tests that read it.
     *
     * @return array<string, CareerResults>
     */
    private static function careers(bool $drops): array
    {
        $key = $drops ? 1 : 0;
        if (!isset(self::$careers[$key])) {
            $careers = [];
            foreach (PlayStyle::cases() as $style) {
                $careers[$style->value] = CareerSimulator::fromBalance(self::balance(), self::catalog(), RandomDice::seeded(1))
                    ->run($style, self::CAREERS, null, CareerSimulator::MAX_DAYS, $drops);
            }
            self::$careers[$key] = $careers;
        }

        return self::$careers[$key];
    }

    private static function armory(): Armory
    {
        return Armory::fromBalance(self::balance(), self::catalog());
    }

    private static function shop(): ShopRules
    {
        return ShopRules::fromBalance(self::balance(), self::armory()->rules());
    }

    private static function catalog(): Catalog
    {
        return Catalog::load(self::ROOT . '/config');
    }

    /**
     * The boss number targets (decision 66) for these numbers.
     *
     * @return list<TargetCheck>
     */
    private static function bossChecks(Balance $balance, int $level): array
    {
        $catalog = self::catalog();

        return Targets::bosses(
            StoryRules::fromBalance($balance, $catalog->story()),
            BossRules::fromBalance($balance, $catalog->story()),
            CombatRules::fromBalance($balance),
            $catalog,
            $level,
        );
    }

    /**
     * The balance file with some of the bosses' numbers changed: by boss id, each number by its name
     * in the bosses section.
     *
     * @param array<string, array<string, int>> $bosses
     */
    private static function withBosses(array $bosses): Balance
    {
        $data = require self::ROOT . '/config/balance.php';
        self::assertIsArray($data);
        $all = $data['bosses'];
        self::assertIsArray($all);
        foreach ($bosses as $id => $numbers) {
            $boss = $all[$id];
            self::assertIsArray($boss);
            $all[$id] = array_replace($boss, $numbers);
        }
        $data['bosses'] = $all;

        return new Balance($data);
    }

    private static function balance(): Balance
    {
        return Balance::load(self::ROOT . '/config/balance.php');
    }
}
