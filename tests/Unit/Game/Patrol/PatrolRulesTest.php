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
        self::assertSame(
            ['russia' => 50, 'el-corredor' => 50, 'china' => 0, 'north-korea' => 0, 'iran-cells' => 0, 'la-llave' => 0],
            $rules->factionWeights(),
            'The other four sides stay off patrol until Phase 3, prompt 2.',
        );

        $catalog = Catalog::load(self::CONFIG);
        foreach (Risk::cases() as $risk) {
            $chances = $rules->enemyChances($risk, $catalog);
            self::assertEqualsWithDelta(1.0, array_sum($chances), 1e-9, $risk->value);
            self::assertEqualsWithDelta($chances['recon-scout'], $chances['halcon'], 1e-9, 'Half Russia, half El Corredor.');
        }
        self::assertEqualsWithDelta(0.18, $rules->enemyChances(Risk::Patrol, $catalog)['motor-rifleman'], 1e-9, 'Rifleman weight 36 of 100, then half.');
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

        // Patrol role weights: scout 1 to 22, rifleman 23 to 58. Russia 1 to 50, El Corredor 51 to 100.
        $rifleman = self::rules()->encounter(Risk::Patrol, $catalog, new ScriptedDice(21, 23, 50, 0));
        self::assertSame('motor-rifleman', $rifleman->enemy?->id);
        self::assertNull($rifleman->event);

        $sicario = self::rules()->encounter(Risk::Patrol, $catalog, new ScriptedDice(100, 58, 51, 0));
        self::assertSame('sicario', $sicario->enemy?->id);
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
        $encounter = self::rules()->encounter(Risk::Quiet, $catalog, new ScriptedDice(100, 1, 100, 0));

        self::assertSame('grunt', $encounter->enemy?->id);
        self::assertEqualsWithDelta(0.55, self::rules()->enemyChances(Risk::Quiet, $catalog)['grunt'], 1e-9);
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

    public function testACopSpotsAnAmbushAndGetsTheUsualResultInstead(): void
    {
        $choice = new Choice('hide', new Outcome(), new Outcome(fight: 'sicario'));

        // "Sometimes" comes up (25 of sometimes_percent 25), then the cop's roll at 75 percent.
        $spotted = self::rules()->choose($choice, new ScriptedDice(25, 75), 75);
        self::assertFalse($spotted->sometimes);
        self::assertTrue($spotted->spotted);
        self::assertNull($spotted->outcome->fight, 'The usual result: no fight.');

        $missed = self::rules()->choose($choice, new ScriptedDice(25, 76), 75);
        self::assertTrue($missed->sometimes);
        self::assertFalse($missed->spotted);
        self::assertSame('sicario', $missed->outcome->fight);
    }

    public function testOnlyACopFacingAnAmbushRollsToSpotIt(): void
    {
        $ambush = new Choice('hide', new Outcome(), new Outcome(fight: 'sicario'));
        $loss = new Choice('wait', new Outcome(), new Outcome(loseSupplies: Size::Small));

        $dice = new ScriptedDice(25);
        self::assertSame('sicario', self::rules()->choose($ambush, $dice)->outcome->fight, 'Anyone else is ambushed.');
        self::assertCount(1, $dice->asked);

        $dice = new ScriptedDice(25);
        self::assertTrue(self::rules()->choose($loss, $dice, 75)->sometimes, 'A cop still loses supplies.');
        self::assertCount(1, $dice->asked, 'No ambush, no roll to spot one.');

        $dice = new ScriptedDice(26);
        self::assertFalse(self::rules()->choose($ambush, $dice, 75)->spotted, 'The usual result needs no spotting.');
        self::assertCount(1, $dice->asked);
    }

    public function testACopSpotsAboutTheirShareOfAmbushesWithSeededDice(): void
    {
        $ambush = new Choice('hide', new Outcome(), new Outcome(fight: 'sicario'));
        $rules = self::rules();
        $dice = RandomDice::seeded(11);

        $ambushes = 0;
        $spotted = 0;
        for ($i = 0; $i < 4000; $i++) {
            $result = $rules->choose($ambush, $dice, 75);
            $ambushes += $result->sometimes || $result->spotted ? 1 : 0;
            $spotted += $result->spotted ? 1 : 0;
        }

        self::assertEqualsWithDelta(0.25, $ambushes / 4000, 0.03, 'Sometimes is 25 percent.');
        self::assertEqualsWithDelta(0.75, $spotted / $ambushes, 0.05, 'A cop spots 75 percent of them.');
    }

    public function testSuppliesFoundArePaidAtTheRisksPay(): void
    {
        $rules = self::rules();
        $found = new Outcome(gainSupplies: Size::Medium);

        // events.supplies.medium is 12.
        self::assertSame(6, $rules->apply($found, Risk::Quiet, 100, 100, 0)->supplies);
        self::assertSame(12, $rules->apply($found, Risk::Patrol, 100, 100, 0)->supplies);
        self::assertSame(24, $rules->apply($found, Risk::Hunt, 100, 100, 0)->supplies);
        self::assertSame(3, $rules->apply(new Outcome(gainSupplies: Size::Small), Risk::Quiet, 100, 100, 0)->supplies, 'Half of 5 rounds up.');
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

        self::assertSame([9, 23], [$quiet->xp, $quiet->supplies], 'XP at 60 percent, supplies at half, with halves rounded up.');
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

        self::assertSame(50, $rules->payPercent(Risk::Quiet));
        self::assertSame(60, $rules->xpPercent(Risk::Quiet), 'A Quiet day earns about half a Patrol day\'s XP.');
        self::assertSame(100, $rules->xpPercent(Risk::Patrol));
        self::assertSame(200, $rules->xpPercent(Risk::Hunt));
        self::assertSame(18, $rules->xp(Risk::Quiet, 30));
        self::assertSame(15, $rules->pay(Risk::Quiet, 30));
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
