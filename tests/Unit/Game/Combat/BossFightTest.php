<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Combat;

use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\EnemyGrowth;
use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\Holdouts;
use FreeCountry\Game\Combat\LogEntry;
use FreeCountry\Game\Combat\LogLine;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\MoveResult;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Combat\Signature;
use FreeCountry\Game\Combat\SignatureMove;
use FreeCountry\Game\Enemy;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Role;
use FreeCountry\Support\SettingsException;
use FreeCountry\Tests\Support\ScriptedDice;
use PHPUnit\Framework\TestCase;

/**
 * The boss fights' signature moves (decision 50), Fall back off in a run, Fight it out off against a
 * boss (decision 67), a run's guards at its guard share (decision 66), and the holdouts after City
 * Hall (decisions 63 and 65), with scripted dice.
 * The rules are CombatRulesTest::small():
 *
 *   The player: health 100, Attack 10, Defense 5. The boss: health 40, Attack 8, Defense 0.
 *   The player hits 90 percent of the time, for 10 at a swing of 100 and 12 at 120.
 *   The boss hits 76 percent of the time, for 6 at a swing of 100. Against cover, 40 percent.
 *   warned-strike: warns 25 percent of the time. The strike does 300 percent of a hit: 19 at a
 *   swing of 100, and cover blocks 80 percent of it, which leaves 4.
 *   extra-guard: under 50 percent of the boss's health, the guard comes for 3 rounds, 20 a round.
 */
final class BossFightTest extends TestCase
{
    private const AT = 1796313600;

    public function testABossFightKeepsTheBossOwnNumbersAtAnyLevelWithFallBackAndFightItOutOff(): void
    {
        $dice = new ScriptedDice(1234);
        $combat = new Combat(CombatRulesTest::small([2 => new EnemyGrowth(150, 150)]), $dice);
        $player = new Fighter(100, 100, 0, 10, 5, 2);
        $fight = $combat->startBoss('boss', self::boss(), self::strike(), $player, self::AT);

        self::assertSame('boss', $fight->enemyId);
        self::assertSame([40, 8, 0], [$fight->enemy->health, $fight->enemy->attack, $fight->enemy->defense], 'A boss doesn\'t grow.');
        self::assertSame(40, $fight->enemyHealth);
        self::assertTrue($fight->noFallBack);
        self::assertNotNull($fight->boss);
        self::assertFalse($fight->warned());
        self::assertSame([[LogLine::Contact, 0, 100]], self::lines($fight));
        self::assertSame([[0, Combat::SEED_MAX]], $dice->asked, 'One roll, for the seed.');

        self::assertFalse($combat->allows($fight, Move::FallBack, $player));
        self::assertFalse($combat->allows($fight, Move::FightItOut, $player), 'Decision 67.');
        foreach ([Move::Attack, Move::Aim, Move::TakeCover] as $move) {
            self::assertTrue($combat->allows($fight, $move, $player), $move->value);
        }
        $this->expectException(\InvalidArgumentException::class);
        $combat->play($fight, Move::FallBack, $player, self::AT);
    }

    /**
     * Decision 67: Fight it out plays Attack every round, so against a boss it would never answer
     * the signature move. It is off in a boss fight with either move, on any round: the first, a
     * warned one and one with the guard firing. Played anyway, the engine refuses it before any roll.
     */
    public function testFightItOutIsOffInABossFightOnEveryRound(): void
    {
        $warned = $this->bossPlay(new ScriptedDice(1, 100, 1), self::bossFight(self::strike()), Move::Attack);
        self::assertTrue($warned->fight->warned());
        $called = $this->bossPlay(new ScriptedDice(1, 100), self::bossFight(self::guard(), true), Move::Attack);
        self::assertSame(3, $called->fight->guardLeft());
        $hurt = self::player(20, 50);

        $dice = new ScriptedDice();
        $combat = new Combat(CombatRulesTest::small(), $dice);
        foreach ([
            'warned-strike, round 1' => [self::bossFight(self::strike()), self::player()],
            'extra-guard, round 1' => [self::bossFight(self::guard()), self::player()],
            'a warned round' => [$warned->fight, $warned->player],
            'the guard firing' => [$called->fight, $called->player],
            'low health' => [self::bossFight(self::strike(), player: $hurt), $hurt],
        ] as $case => [$fight, $player]) {
            self::assertTrue($fight->isOpen(), $case);
            self::assertFalse($combat->allows($fight, Move::FightItOut, $player), $case);
            self::assertTrue($combat->allows($fight, Move::Attack, $player), $case);
            try {
                $combat->play($fight, Move::FightItOut, $player, self::AT);
                self::fail('Fight it out must be refused: ' . $case);
            } catch (\InvalidArgumentException $exception) {
                self::assertSame('Fight it out isn\'t allowed now.', $exception->getMessage(), $case);
            }
        }
        self::assertSame([], $dice->asked, 'Nothing rolled.');
    }

    public function testAGuardFightInARunHasFallBackOff(): void
    {
        $combat = new Combat(CombatRulesTest::small(), new ScriptedDice(1234));
        $fight = $combat->startGuard(self::grunt(), self::player(), self::AT, 100);

        self::assertTrue($fight->noFallBack);
        self::assertNull($fight->boss);
        self::assertFalse($fight->holdout);
        self::assertFalse($combat->allows($fight, Move::FallBack, self::player()));
        self::assertTrue($combat->allows($fight, Move::Bandage, self::player(60, 20)), 'Bandages work.');
        self::assertTrue(Fight::fromJson($fight->toJson())->noFallBack, 'Kept with the fight.');
    }

    /**
     * Decision 67: a run's guards keep Fight it out. It plays Attack until the fight ends, as on
     * patrol.
     */
    public function testAGuardFightInARunKeepsFightItOut(): void
    {
        // The seed, then two hits of 10 on the grunt's 20 health, and a miss in between.
        $dice = new ScriptedDice(1234, 1, 100, 77, 1, 100);
        $combat = new Combat(CombatRulesTest::small(), $dice);
        $fight = $combat->startGuard(self::grunt(), self::player(), self::AT, 100);
        self::assertTrue($combat->allows($fight, Move::FightItOut, self::player()));

        $won = $combat->play($fight, Move::FightItOut, self::player(), self::AT);

        self::assertSame(FightStatus::Won, $won->fight->status);
        self::assertSame([
            [LogLine::FightItOut, 1, 100],
            [LogLine::AttackHit, 1, 100, 10], [LogLine::EnemyMiss, 1, 100],
            [LogLine::AttackHit, 2, 100, 10], [LogLine::Down, 2, 100], [LogLine::Win, 2, 100],
        ], self::lines($won->fight, 1));
        self::assertSame(0, $dice->left());
    }

    /**
     * Decision 66: a run's guards fight at the run's guard share of their grown health and Attack.
     * Defense stays, and the share is kept with the fight, so a balance change never changes a guard
     * that is already in a fight.
     */
    public function testAGuardHasTheRunsShareOfTheGrownEnemysHealthAndAttack(): void
    {
        $combat = new Combat(CombatRulesTest::small([2 => new EnemyGrowth(125, 125), 3 => new EnemyGrowth(150, 150)]), new ScriptedDice(1234, 1234));
        $player = new Fighter(100, 100, 0, 10, 5, 3);
        $guard = $combat->startGuard(self::grunt(), $player, self::AT, 85);

        // Grown to level 3 first: health 30 and Attack 12. Then 85 percent of each, rounded, halves up.
        self::assertSame([26, 10, 0], [$guard->enemy->health, $guard->enemy->attack, $guard->enemy->defense]);
        self::assertSame(26, $guard->enemyHealth);
        self::assertTrue($guard->noFallBack);
        self::assertFalse($guard->holdout, 'A guard is no holdout.');
        self::assertSame($guard->enemy->toArray(), Fight::fromJson($guard->toJson())->enemy->toArray(), 'Kept with the fight.');

        $full = $combat->startGuard(self::grunt(), $player, self::AT, 100);
        self::assertSame([30, 12, 0], [$full->enemy->health, $full->enemy->attack, $full->enemy->defense], 'At 100 percent, the grown numbers.');
    }

    public function testTheBossWarnsInPlaceOfItsAttackAndStrikesOnItsNextTurn(): void
    {
        // Round 1: a hit, then the warning roll comes up (25 of 25) in place of the boss's attack.
        $dice = new ScriptedDice(1, 100, 25);
        $first = $this->bossPlay($dice, self::bossFight(self::strike()), Move::Attack);
        self::assertSame([[LogLine::AttackHit, 1, 100, 10], [LogLine::Warning, 1, 100]], self::lines($first->fight, 1));
        self::assertTrue($first->fight->warned());
        self::assertSame([[1, 100], [80, 120], [1, 100]], $dice->asked, 'No roll to hit after the warning.');

        // Round 2: the strike can't miss: only its swing, for 300 percent of a hit.
        $dice = new ScriptedDice(1, 100, 100);
        $second = $this->bossPlay($dice, $first->fight, Move::Attack, $first->player);
        self::assertSame([[LogLine::AttackHit, 2, 100, 10], [LogLine::StrikeOpen, 2, 81, 19]], self::lines($second->fight, 2));
        self::assertSame(81, $second->player->health);
        self::assertFalse($second->fight->warned());
        self::assertSame([[1, 100], [80, 120], [80, 120]], $dice->asked);

        // Round 3: no warning (26), so the boss attacks as any enemy does, and misses.
        $dice = new ScriptedDice(1, 100, 26, 77);
        $third = $this->bossPlay($dice, $second->fight, Move::Attack, $second->player);
        self::assertSame([[LogLine::AttackHit, 3, 81, 10], [LogLine::EnemyMiss, 3, 81]], self::lines($third->fight, 3));
        self::assertSame(0, $dice->left());
    }

    public function testTakeCoverOnTheWarnedRoundBlocksMostOfTheStrike(): void
    {
        $warned = $this->bossPlay(new ScriptedDice(1, 100, 1), self::bossFight(self::strike()), Move::Attack);
        self::assertTrue($warned->fight->warned());

        $dice = new ScriptedDice(100);
        $cover = $this->bossPlay($dice, $warned->fight, Move::TakeCover, $warned->player);

        self::assertSame([[LogLine::TakeCover, 2, 100], [LogLine::StrikeCover, 2, 96, 4]], self::lines($cover->fight, 2), '4 of the 19.');
        self::assertSame([[80, 120]], $dice->asked, 'Only the strike\'s swing.');
        self::assertSame(Setup::Steady, $cover->fight->setup, 'Cover still steadies the next attack.');
        self::assertFalse($cover->fight->warned());
    }

    public function testAFirefighterTakesALittleLessFromTheStrike(): void
    {
        $firefighter = new Fighter(100, 100, 0, 10, 5, 1, 0, 10);
        $warned = $this->bossPlay(new ScriptedDice(1, 100, 1), self::bossFight(self::strike(), player: $firefighter), Move::Attack, $firefighter);
        $struck = $this->bossPlay(new ScriptedDice(1, 100, 120), $warned->fight, Move::Attack, $warned->player);

        self::assertSame([LogLine::StrikeOpen, 2, 78, 22], self::lines($struck->fight, 2)[1], '290 percent of a hit, not 300: 22, not 23.');
    }

    public function testTheExtraGuardComesOnceUnderTheLineFiresForItsRoundsThenLeaves(): void
    {
        $dice = new ScriptedDice(
            1, 100, 77, // 1: a hit leaves the boss at 30 of 40, over the line. It attacks and misses.
            1, 120,     // 2: a hit of 12 leaves it at 18, under half. It calls the guard: no roll.
            91, 77,     // 3: both miss. The guard fires.
            41,         // 4: cover. The boss misses. The guard fires through cover.
            99, 77,     // 5: both miss, the steady shot too. The guard fires a third time and leaves.
            91, 77,     // 6: both miss. No second guard.
        );
        $combat = new Combat(CombatRulesTest::small(), $dice);
        $result = new MoveResult(self::bossFight(self::guard()), self::player());
        $guardLeft = [];
        foreach ([Move::Attack, Move::Attack, Move::Attack, Move::TakeCover, Move::Attack, Move::Attack] as $move) {
            $result = $combat->play($result->fight, $move, $result->player, self::AT);
            $guardLeft[] = $result->fight->guardLeft();
        }

        self::assertSame([
            [LogLine::AttackHit, 1, 100, 10], [LogLine::EnemyMiss, 1, 100],
            [LogLine::AttackHit, 2, 100, 12], [LogLine::GuardCall, 2, 100],
            [LogLine::AttackMiss, 3, 100], [LogLine::EnemyMiss, 3, 100], [LogLine::GuardFires, 3, 80, 20],
            [LogLine::TakeCover, 4, 80], [LogLine::EnemyMiss, 4, 80], [LogLine::GuardFires, 4, 60, 20],
            [LogLine::AttackMiss, 5, 60], [LogLine::EnemyMiss, 5, 60], [LogLine::GuardFires, 5, 40, 20], [LogLine::GuardLeaves, 5, 40],
            [LogLine::AttackMiss, 6, 40], [LogLine::EnemyMiss, 6, 40],
        ], self::lines($result->fight, 1));
        self::assertSame([0, 3, 2, 1, 0, 0], $guardLeft);
        self::assertSame(18, $result->fight->enemyHealth, 'The guard can\'t be targeted: every hit is the boss\'s.');
        self::assertSame(0, $dice->left());
    }

    public function testTheGuardHitsAFirefighterALittleLessAndStopsWhenThePlayerIsDown(): void
    {
        $firefighter = new Fighter(100, 100, 0, 10, 5, 1, 0, 10);
        $combat = new Combat(CombatRulesTest::small(), new ScriptedDice(1, 120, 77, 1, 120, 91, 77));
        $first = $combat->play(self::bossFight(self::guard(), player: $firefighter), Move::Attack, $firefighter, self::AT);
        $called = $combat->play($first->fight, Move::Attack, $first->player, self::AT);
        $fired = $combat->play($called->fight, Move::Attack, $called->player, self::AT);
        self::assertSame([LogLine::GuardFires, 3, 82, 18], self::lines($fired->fight, 3)[2], '90 percent of 20.');

        // A hit that takes the player down ends it: the guard has no one to fire at.
        $low = new Fighter(5, 100, 0, 10, 5);
        $down = (new Combat(CombatRulesTest::small(), new ScriptedDice(91, 1, 100)))->play($fired->fight, Move::Attack, $low, self::AT);
        self::assertSame(FightStatus::Lost, $down->fight->status);
        self::assertSame([[LogLine::AttackMiss, 4, 5], [LogLine::EnemyAttack, 4, 0, 6], [LogLine::Lose, 4, 0]], self::lines($down->fight, 4));
    }

    public function testTheDevToolsMakeTheBossNextTurnItsSignatureMove(): void
    {
        // The warning comes with no roll for it.
        $dice = new ScriptedDice(1, 100);
        $warned = $this->bossPlay($dice, self::bossFight(self::strike(), true), Move::Attack);
        self::assertTrue($warned->fight->warned());
        self::assertFalse($warned->fight->boss->force ?? true, 'Once.');
        self::assertSame(0, $dice->left());

        // The guard comes at once, over the line.
        $dice = new ScriptedDice(1, 100);
        $called = $this->bossPlay($dice, self::bossFight(self::guard(), true), Move::Attack);
        self::assertSame([[LogLine::AttackHit, 1, 100, 10], [LogLine::GuardCall, 1, 100]], self::lines($called->fight, 1));
        self::assertSame(30, $called->fight->enemyHealth);
        self::assertSame(3, $called->fight->guardLeft());
    }

    public function testABossFightSurvivesTheTripThroughTheDatabase(): void
    {
        $warned = $this->bossPlay(new ScriptedDice(1, 100, 1), self::bossFight(self::strike()), Move::Attack);
        $called = $this->bossPlay(new ScriptedDice(1, 100), self::bossFight(self::guard(), true), Move::Attack);

        foreach ([$warned->fight, $called->fight] as $fight) {
            $copy = Fight::fromJson($fight->toJson());
            self::assertSame($fight->toArray(), $copy->toArray());
            self::assertSame([$fight->warned(), $fight->guardLeft(), true], [$copy->warned(), $copy->guardLeft(), $copy->noFallBack]);
        }
        self::assertTrue(Fight::fromJson($warned->fight->toJson())->warned());
        self::assertSame(3, Fight::fromJson($called->fight->toJson())->guardLeft());
    }

    public function testAPatrolFightStoresNoneOfTheRunsFieldsSoTheReleaseBeforeCanReadIt(): void
    {
        $fight = (new Combat(CombatRulesTest::small(), new ScriptedDice(1234)))->start(self::grunt(), self::player(), self::AT);
        $data = $fight->toArray();

        foreach (['no_fall_back', 'holdout', 'boss'] as $key) {
            self::assertArrayNotHasKey($key, $data);
        }
        $copy = Fight::fromJson($fight->toJson());
        self::assertSame([false, false, null], [$copy->noFallBack, $copy->holdout, $copy->boss]);
    }

    public function testABrokenStoredBossIsRefused(): void
    {
        $data = self::bossFight(self::strike())->toArray();
        $data['boss'] = ['signature' => ['move' => 'tantrum'], 'warned' => false, 'guard_called' => false, 'guard_left' => 0, 'force' => false];

        $this->expectException(\UnexpectedValueException::class);
        Fight::fromJson(json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function testAHoldoutHasItsShareOfTheGrownEnemysHealthAndAttackAndPays(): void
    {
        $combat = new Combat(CombatRulesTest::small([2 => new EnemyGrowth(125, 125), 3 => new EnemyGrowth(150, 150)]), new ScriptedDice(1234, 1234));
        $player = new Fighter(100, 100, 0, 10, 5, 3);
        $holdout = $combat->start(self::grunt(), $player, self::AT, new Holdouts(67, 88));

        // Grown to level 3 first: health 30 and Attack 12. Then 67 percent of each. Defense stays.
        self::assertTrue($holdout->holdout);
        self::assertSame([20, 8, 0], [$holdout->enemy->health, $holdout->enemy->attack, $holdout->enemy->defense]);
        self::assertSame(20, $holdout->enemyHealth);
        self::assertSame([9, 26], [$holdout->enemy->xp, $holdout->enemy->supplies], '88 percent of 10 XP and 30 supplies.');
        self::assertFalse($holdout->noFallBack, 'A patrol fight: Fall back works.');

        $copy = Fight::fromJson($holdout->toJson());
        self::assertTrue($copy->holdout);
        self::assertSame($holdout->enemy->toArray(), $copy->enemy->toArray(), 'Kept with the fight.');

        $plain = $combat->start(self::grunt(), $player, self::AT);
        self::assertFalse($plain->holdout);
        self::assertSame([30, 12, 10, 30], [$plain->enemy->health, $plain->enemy->attack, $plain->enemy->xp, $plain->enemy->supplies]);
    }

    public function testTheHoldoutsAndSignatureNumbersAreChecked(): void
    {
        self::assertSame(1, (new Holdouts(1, 0))->weaken(new EnemyStats(1, 1, 0, 1, 1))->health, 'Health is at least 1.');
        foreach ([
            static fn (): Holdouts => new Holdouts(0, 50),
            static fn (): Holdouts => new Holdouts(101, 50),
            static fn (): Holdouts => new Holdouts(50, 101),
            static fn (): Signature => new Signature(SignatureMove::WarnedStrike, warnPercent: 0, strikePercent: 300, coverBlockPercent: 80),
            static fn (): Signature => new Signature(SignatureMove::WarnedStrike, warnPercent: 25, strikePercent: 99, coverBlockPercent: 80),
            static fn (): Signature => new Signature(SignatureMove::WarnedStrike, warnPercent: 25, strikePercent: 300, coverBlockPercent: 101),
            static fn (): Signature => new Signature(SignatureMove::ExtraGuard, belowPercent: 100, guardDamage: 20, guardRounds: 3),
            static fn (): Signature => new Signature(SignatureMove::ExtraGuard, belowPercent: 50, guardDamage: 0, guardRounds: 3),
            static fn (): Signature => new Signature(SignatureMove::ExtraGuard, belowPercent: 50, guardDamage: 20, guardRounds: 0),
        ] as $index => $make) {
            try {
                $make();
                self::fail('Numbers ' . $index . ' must be refused.');
            } catch (SettingsException $exception) {
                self::assertStringContainsString('It must be', $exception->getMessage());
            }
        }
    }

    private function bossPlay(ScriptedDice $dice, Fight $fight, Move $move, ?Fighter $player = null): MoveResult
    {
        return (new Combat(CombatRulesTest::small(), $dice))->play($fight, $move, $player ?? self::player(), self::AT);
    }

    private static function bossFight(Signature $signature, bool $force = false, ?Fighter $player = null): Fight
    {
        return (new Combat(CombatRulesTest::small(), new ScriptedDice(1234)))->startBoss('boss', self::boss(), $signature, $player ?? self::player(), self::AT, $force);
    }

    private static function boss(): EnemyStats
    {
        return new EnemyStats(40, 8, 0, 100, 200);
    }

    private static function strike(): Signature
    {
        return new Signature(SignatureMove::WarnedStrike, warnPercent: 25, strikePercent: 300, coverBlockPercent: 80);
    }

    private static function guard(): Signature
    {
        return new Signature(SignatureMove::ExtraGuard, belowPercent: 50, guardDamage: 20, guardRounds: 3);
    }

    private static function player(int $health = 100, int $supplies = 0): Fighter
    {
        return CombatRulesTest::smallPlayer($health, $supplies);
    }

    private static function grunt(): Enemy
    {
        return new Enemy('grunt', Faction::Russia, Role::Rifleman);
    }

    /**
     * The log the player reads as [line, round, hp] or [line, round, hp, dmg], from round $from on.
     *
     * @return list<list<LogLine|int>>
     */
    private static function lines(Fight $fight, int $from = 0): array
    {
        $lines = [];
        foreach ($fight->shownLog() as $entry) {
            if ($entry->round >= $from) {
                $lines[] = self::line($entry);
            }
        }

        return $lines;
    }

    /**
     * @return list<LogLine|int>
     */
    private static function line(LogEntry $entry): array
    {
        $line = [$entry->line, $entry->round, $entry->hp];
        if ($entry->dmg !== null) {
            $line[] = $entry->dmg;
        }

        return $line;
    }
}
