<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Patrol;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Choice;
use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Outcome;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\RandomDice;
use FreeCountry\Game\Size;
use FreeCountry\Game\Story\StoryChance;
use FreeCountry\Support\SettingsException;
use FreeCountry\Tests\Support\ScriptedDice;
use PHPUnit\Framework\TestCase;

/**
 * What a patrol runs into, how an event choice ends, and what each result pays or costs, with
 * the numbers in config/balance.php.
 */
final class PatrolRulesTest extends TestCase
{
    private const CONFIG = __DIR__ . '/../../../../config';

    private const BALANCE = self::CONFIG . '/balance.php';

    public function testEventsAreAboutOneInFiveOnPatrolMoreOnQuietLessOnHunt(): void
    {
        $rules = self::rules();

        self::assertSame(20, $rules->eventPercent(Risk::Patrol));
        self::assertGreaterThan($rules->eventPercent(Risk::Patrol), $rules->eventPercent(Risk::Quiet));
        self::assertLessThan($rules->eventPercent(Risk::Patrol), $rules->eventPercent(Risk::Hunt));
    }

    public function testScoutsMostlyOnQuietHeaviesMostlyOnHuntAndHalfEachSide(): void
    {
        $rules = self::rules();

        $quiet = $rules->roleWeights(Risk::Quiet);
        $hunt = $rules->roleWeights(Risk::Hunt);
        arsort($quiet);
        arsort($hunt);
        self::assertSame('scout', array_key_first($quiet));
        self::assertSame('heavy', array_key_first($hunt));

        $catalog = Catalog::load(self::CONFIG);
        foreach (Risk::cases() as $risk) {
            $chances = $rules->enemyChances($risk, $catalog);
            self::assertEqualsWithDelta(1.0, array_sum($chances), 1e-9, $risk->value);
            self::assertEqualsWithDelta($chances['recon-scout'], $chances['halcon'], 1e-9, 'Russia and El Corredor alike.');
            self::assertEqualsWithDelta($chances['pathfinder'], $chances['spotter'], 1e-9, 'China and La Llave alike.');
        }
        self::assertEqualsWithDelta(0.12, $rules->enemyChances(Risk::Patrol, $catalog)['motor-rifleman'], 1e-9, 'Rifleman weight 36 of 100, then 4 of 12.');
        self::assertEqualsWithDelta(0.03, $rules->enemyChances(Risk::Patrol, $catalog)['kpa-rifleman'], 1e-9, 'Rifleman weight 36 of 100, then 1 of 12.');
    }

    public function testTwoThirdsOfFightsAreRussiaAndElCorredorAndEachOtherSideAboutOnceAPatrolDay(): void
    {
        $rules = self::rules();
        $catalog = Catalog::load(self::CONFIG);
        $balance = Balance::load(self::BALANCE);

        $weights = $rules->factionWeights();
        self::assertSame(['russia' => 4, 'el-corredor' => 4, 'china' => 1, 'north-korea' => 1, 'iran-cells' => 1, 'la-llave' => 1], $weights);
        $total = array_sum($weights);
        self::assertEqualsWithDelta(2 / 3, ($weights['russia'] + $weights['el-corredor']) / $total, 1e-9);

        // By enemy, on every risk: each side's share is its weight's.
        foreach (Risk::cases() as $risk) {
            $bySide = [];
            foreach ($rules->enemyChances($risk, $catalog) as $id => $chance) {
                $side = $catalog->enemy($id)->faction->value;
                $bySide[$side] = ($bySide[$side] ?? 0.0) + $chance;
            }
            foreach ($weights as $side => $weight) {
                self::assertEqualsWithDelta($weight / $total, $bySide[$side] ?? 0.0, 1e-9, $risk->value . ', ' . $side);
            }
        }

        // A Patrol day: 15 patrols, 80 percent fights, each fight 1 in 12 for an outside side.
        $fights = $balance->int('patrol.per_day') * (100 - $rules->eventPercent(Risk::Patrol)) / 100;
        foreach (['china', 'north-korea', 'iran-cells', 'la-llave'] as $side) {
            self::assertEqualsWithDelta(1.0, $fights * $weights[$side] / $total, 0.2, $side . ' about once a Patrol day');
        }

        // And the dice agree: 12,000 seeded encounters.
        $dice = RandomDice::seeded(11);
        $seen = [];
        $count = 0;
        for ($i = 0; $i < 12000; $i++) {
            $enemy = $rules->encounter(Risk::Patrol, $catalog, $dice)->enemy;
            if ($enemy !== null) {
                $seen[$enemy->faction->value] = ($seen[$enemy->faction->value] ?? 0) + 1;
                $count++;
            }
        }
        self::assertEqualsWithDelta(2 / 3, (($seen['russia'] ?? 0) + ($seen['el-corredor'] ?? 0)) / $count, 0.02);
        foreach (['china', 'north-korea', 'iran-cells', 'la-llave'] as $side) {
            self::assertEqualsWithDelta(1 / 12, ($seen[$side] ?? 0) / $count, 0.01, $side);
        }
    }

    public function testARadioTurnsUpMoreEvents(): void
    {
        $rules = self::rules();

        self::assertSame(20, $rules->eventChance(Risk::Patrol));
        self::assertSame(30, $rules->eventChance(Risk::Patrol, 10), 'A grade 2 radio adds 10.');
        self::assertSame(100, $rules->eventChance(Risk::Patrol, 500), 'Never past 100.');
        self::assertSame(20, $rules->eventChance(Risk::Patrol, -5), 'Never below the risk\'s own.');

        // The event roll comes up at 30 with the radio, where a plain patrol would fight.
        $catalog = Catalog::load(self::CONFIG);
        self::assertNotNull($rules->encounter(Risk::Patrol, $catalog, new ScriptedDice(30, 0), 10)->event);
        self::assertNull($rules->encounter(Risk::Patrol, $catalog, new ScriptedDice(30, 23, 1, 0))->event);
    }

    public function testAPatrolIsAnEventWhenTheEventRollComesUp(): void
    {
        $catalog = Catalog::load(self::CONFIG);
        $dice = new ScriptedDice(20, 0);

        $encounter = self::rules()->encounter(Risk::Patrol, $catalog, $dice);

        self::assertSame(array_key_first($catalog->events()), $encounter->event?->id);
        self::assertNull($encounter->enemy);
        self::assertSame([[1, 100], [0, count($catalog->events()) - 1]], $dice->asked, 'The event chance, then any event.');
    }

    public function testOtherwiseItIsAFightWithAnEnemyByRoleAndSide(): void
    {
        $catalog = Catalog::load(self::CONFIG);

        // Patrol role weights: scout 1 to 22, rifleman 23 to 58. Sides by weight, 1 to 12: Russia
        // 1 to 4, El Corredor 5 to 8, then China, North Korea, Iran's cells and La Llave.
        $rifleman = self::rules()->encounter(Risk::Patrol, $catalog, new ScriptedDice(21, 23, 4, 0));
        self::assertSame('motor-rifleman', $rifleman->enemy?->id);
        self::assertNull($rifleman->event);

        $sicario = self::rules()->encounter(Risk::Patrol, $catalog, new ScriptedDice(100, 58, 5, 0));
        self::assertSame('sicario', $sicario->enemy?->id);

        foreach ([9 => 'pla-infantryman', 10 => 'kpa-rifleman', 11 => 'insurgent-rifleman', 12 => 'gunrunner'] as $roll => $id) {
            self::assertSame($id, self::rules()->encounter(Risk::Patrol, $catalog, new ScriptedDice(100, 58, $roll, 0))->enemy?->id);
        }
    }

    public function testAStoryEventTakesThePlaceOfANormalEventAtTheStoryShare(): void
    {
        $catalog = Catalog::load(self::CONFIG);
        $story = new StoryChance([$catalog->event('story-1'), $catalog->event('story-2'), $catalog->event('story-3')], 75);

        // The event roll, then the story's share, then any of the open story events.
        $dice = new ScriptedDice(20, 75, 1);
        $encounter = self::rules()->encounter(Risk::Patrol, $catalog, $dice, 0, $story);
        self::assertTrue($encounter->story);
        self::assertSame('story-2', $encounter->event?->id);
        self::assertSame([[1, 100], [1, 100], [0, 2]], $dice->asked);

        // Past the share, a normal event.
        $normal = self::rules()->encounter(Risk::Patrol, $catalog, new ScriptedDice(20, 76, 0), 0, $story);
        self::assertFalse($normal->story);
        self::assertSame(array_key_first($catalog->events()), $normal->event?->id);

        // A story event never adds an event: past the event roll it is a fight, and the share isn't rolled.
        $dice = new ScriptedDice(21, 23, 4, 0);
        $fight = self::rules()->encounter(Risk::Patrol, $catalog, $dice, 0, $story);
        self::assertSame('motor-rifleman', $fight->enemy?->id);
        self::assertFalse($fight->story);
        self::assertCount(4, $dice->asked);

        // With no story event open, nothing about the story is rolled.
        $dice = new ScriptedDice(20, 0);
        self::assertFalse(self::rules()->encounter(Risk::Patrol, $catalog, $dice, 0, StoryChance::none())->story);
        self::assertCount(2, $dice->asked);
    }

    public function testTheDevToolsCanMakeThePatrolAStoryEvent(): void
    {
        $catalog = Catalog::load(self::CONFIG);
        $dice = new ScriptedDice(0);

        $encounter = self::rules()->encounter(Risk::Hunt, $catalog, $dice, 0, new StoryChance([$catalog->event('story-4')], 75, true));

        self::assertTrue($encounter->story);
        self::assertSame('story-4', $encounter->event?->id);
        self::assertSame([[0, 0]], $dice->asked, 'No event roll and no share roll.');
    }

    public function testWhileAStepWaitsEveryPatrolIsAStoryEvent(): void
    {
        $catalog = Catalog::load(self::CONFIG);
        $waiting = new StoryChance([$catalog->event('story-1'), $catalog->event('story-3')], 75, false, true);

        foreach ([Risk::Quiet, Risk::Patrol, Risk::Hunt] as $risk) {
            $dice = new ScriptedDice(1);
            $encounter = self::rules()->encounter($risk, $catalog, $dice, 0, $waiting);
            self::assertTrue($encounter->story, 'Decision 59.');
            self::assertSame('story-3', $encounter->event?->id);
            self::assertSame([[0, 1]], $dice->asked, 'Only which open event: no event roll and no share roll.');
        }

        // With nothing open, a waiting step changes nothing: the usual event roll.
        $dice = new ScriptedDice(21, 23, 4, 0);
        $fight = self::rules()->encounter(Risk::Patrol, $catalog, $dice, 0, new StoryChance([], 0, false, true));
        self::assertFalse($fight->story);
        self::assertSame('motor-rifleman', $fight->enemy?->id);
    }

    public function testASideWithoutTheRoleFallsBackToAnyEnemyOfTheRole(): void
    {
        $catalog = Catalog::fromArrays(
            [
                'grunt' => ['faction' => 'russia', 'role' => 'scout'],
                'brute' => ['faction' => 'russia', 'role' => 'heavy'],
                'lookout' => ['faction' => 'el-corredor', 'role' => 'rifleman'],
                'medic' => ['faction' => 'el-corredor', 'role' => 'specialist'],
            ],
            ['quiet' => ['move-on' => ['always' => []]]],
        );

        // A scout from El Corredor: it has none, so the Russian scout comes.
        $encounter = self::rules()->encounter(Risk::Quiet, $catalog, new ScriptedDice(100, 1, 5, 0));
        self::assertSame('grunt', $encounter->enemy?->id);
        // A side with no enemies at all falls back the same way.
        $encounter = self::rules()->encounter(Risk::Quiet, $catalog, new ScriptedDice(100, 1, 12, 0));

        self::assertSame('grunt', $encounter->enemy?->id);
        self::assertEqualsWithDelta(0.54, self::rules()->enemyChances(Risk::Quiet, $catalog)['grunt'], 1e-9);
    }

    public function testAChoiceWithOneResultNeedsNoRoll(): void
    {
        $choice = new Choice('move-on', new Outcome(gainSupplies: Size::Small));
        $dice = new ScriptedDice();

        $result = self::rules()->choose($choice, $dice);

        self::assertFalse($result->sometimes);
        self::assertSame(Size::Small, $result->outcome->gainSupplies);
        self::assertSame([], $dice->asked);
    }

    public function testAChoiceWithTwoResultsEndsTheRareWayAtSometimesPercent(): void
    {
        $choice = new Choice('hide', new Outcome(), new Outcome(fight: 'sicario'));

        $sometimes = self::rules()->choose($choice, new ScriptedDice(25));
        self::assertTrue($sometimes->sometimes);
        self::assertSame('sicario', $sometimes->outcome->fight);

        $usually = self::rules()->choose($choice, new ScriptedDice(26));
        self::assertFalse($usually->sometimes);
        self::assertNull($usually->outcome->fight);
    }

    public function testSuppliesFoundArePaidAtTheRisksPay(): void
    {
        $rules = self::rules();
        $found = new Outcome(gainSupplies: Size::Medium);

        // events.supplies.medium is 12. Quiet pays three quarters: 9.
        self::assertSame(9, $rules->apply($found, Risk::Quiet, 100, 100, 0)->supplies);
        self::assertSame(12, $rules->apply($found, Risk::Patrol, 100, 100, 0)->supplies);
        self::assertSame(24, $rules->apply($found, Risk::Hunt, 100, 100, 0)->supplies);
        self::assertSame(4, $rules->apply(new Outcome(gainSupplies: Size::Small), Risk::Quiet, 100, 100, 0)->supplies, 'Three quarters of 5 is 3.75: 4.');
    }

    public function testLostSuppliesComeOutOfCarriedSuppliesAndNeverGoBelowZero(): void
    {
        $rules = self::rules();
        $lost = new Outcome(loseSupplies: Size::Medium);

        self::assertSame(-12, $rules->apply($lost, Risk::Hunt, 100, 100, 50)->supplies, 'A loss is not scaled by risk.');
        self::assertSame(-5, $rules->apply($lost, Risk::Patrol, 100, 100, 5)->supplies);
        self::assertSame(0, $rules->apply($lost, Risk::Patrol, 100, 100, 0)->supplies);
    }

    public function testAnEventNeverDropsAPlayerBelowOneHealth(): void
    {
        $rules = self::rules();
        $hurt = new Outcome(loseHealth: Size::Medium);

        // events.health_percent.medium is 25: 25 of 100.
        self::assertSame(-25, $rules->apply($hurt, Risk::Patrol, 80, 100, 0)->health);
        self::assertSame(-9, $rules->apply($hurt, Risk::Patrol, 10, 100, 0)->health, 'Down to 1, no further.');
        self::assertSame(0, $rules->apply($hurt, Risk::Patrol, 1, 100, 0)->health);
    }

    public function testHealthFoundNeverGoesPastFull(): void
    {
        $rules = self::rules();
        $healed = new Outcome(gainHealth: Size::Small);

        // events.health_percent.small is 10.
        self::assertSame(10, $rules->apply($healed, Risk::Quiet, 50, 100, 0)->health, 'Health is not scaled by risk.');
        self::assertSame(4, $rules->apply($healed, Risk::Hunt, 96, 100, 0)->health);
        self::assertTrue($rules->apply(new Outcome(), Risk::Patrol, 50, 100, 10)->isNothing());
    }

    public function testAWinPaysTheEnemysXpAndSuppliesAtTheRisksPay(): void
    {
        $rules = self::rules();
        $rifleman = new EnemyStats(30, 13, 3, 15, 45);

        $quiet = $rules->reward($rifleman, Risk::Quiet);
        $hunt = $rules->reward($rifleman, Risk::Hunt);

        self::assertSame([9, 34], [$quiet->xp, $quiet->supplies], 'XP at 60 percent, supplies at three quarters, each to the nearest whole number.');
        self::assertSame([15, 45], [$rules->reward($rifleman, Risk::Patrol)->xp, $rules->reward($rifleman, Risk::Patrol)->supplies]);
        self::assertSame([30, 90], [$hunt->xp, $hunt->supplies]);
        self::assertSame(0, $quiet->health);
    }

    public function testAHuntersWinPaysMoreSuppliesButNoMoreXp(): void
    {
        $rules = self::rules();
        $rifleman = new EnemyStats(30, 13, 3, 15, 45);

        // 10 percent more on the risk's pay: 45 + 4.5, rounded up to 50. Hunt: 90 + 9 = 99.
        self::assertSame([15, 50], [$rules->reward($rifleman, Risk::Patrol, 10)->xp, $rules->reward($rifleman, Risk::Patrol, 10)->supplies]);
        self::assertSame([30, 99], [$rules->reward($rifleman, Risk::Hunt, 10)->xp, $rules->reward($rifleman, Risk::Hunt, 10)->supplies]);
    }

    public function testQuietsXpPaySplitsFromItsSupplyPay(): void
    {
        $rules = self::rules();

        self::assertSame(75, $rules->payPercent(Risk::Quiet));
        self::assertSame(60, $rules->xpPercent(Risk::Quiet), 'A Quiet day earns about half a Patrol day\'s XP.');
        self::assertSame(100, $rules->xpPercent(Risk::Patrol));
        self::assertSame(200, $rules->xpPercent(Risk::Hunt));
        self::assertSame(18, $rules->xp(Risk::Quiet, 30));
        self::assertSame(23, $rules->pay(Risk::Quiet, 30), '75 percent of 30 is 22.5, rounded up.');
    }

    public function testEveryBadNumberIsNamed(): void
    {
        try {
            new PatrolRules(
                ['quiet' => ['event' => 120, 'pay' => 50, 'xp' => 1001, 'roles' => ['scout' => 0, 'rifleman' => 0, 'specialist' => 0, 'heavy' => 0]]],
                ['russia' => 50],
                25,
                ['small' => 5, 'medium' => 12],
                ['small' => 10, 'medium' => 250],
            );
            self::fail('Bad numbers must be refused.');
        } catch (SettingsException $exception) {
            $message = $exception->getMessage();
        }

        foreach ([
            "The patrol numbers in the balance file don't work:",
            'patrol.risks.quiet.event_percent is 120. It must be 0 to 100.',
            'patrol.risks.quiet.xp_percent is 1001. It must be 0 to 1000.',
            'patrol.risks.patrol is missing.',
            'patrol.risks.hunt is missing.',
            'patrol.risks.quiet.roles: at least one weight must be above 0.',
            'patrol.factions must give a weight to each of: china, el-corredor, iran-cells, la-llave, north-korea, russia.',
            'events.health_percent.medium is 250. It must be 0 to 100.',
        ] as $expected) {
            self::assertStringContainsString($expected, $message);
        }
    }

    private static function rules(): PatrolRules
    {
        return PatrolRules::fromBalance(Balance::load(self::CONFIG . '/balance.php'));
    }
}
