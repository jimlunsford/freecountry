<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Combat;

use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\EnemyGrowth;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\LogEntry;
use FreeCountry\Game\Combat\LogLine;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\MoveResult;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Enemy;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Role;
use FreeCountry\Tests\Support\ScriptedDice;
use PHPUnit\Framework\TestCase;

/**
 * Every move, with scripted dice. The rules are CombatRulesTest::small():
 *
 *   The player: Attack 10, Defense 5. The enemy: health 20, Attack 8, Defense 0.
 *   The player hits 90 percent of the time, for the swing / 10: 8 to 12. An aimed shot hits
 *   95 percent of the time, for half again as much: 15 at a swing of 100. A steady shot, after
 *   taking cover, hits 94 percent of the time, for a fifth more: 12 at a swing of 100.
 *   The enemy hits 76 percent of the time, for 6 at a swing of 100. Against cover it hits 40
 *   percent of the time, the least it can, for 3.
 *   Fall back works 60 percent of the time. A bandage heals 15 for 20 supplies.
 *   The low-health line is 30.
 */
final class CombatTest extends TestCase
{
    private const AT = 1796313600;

    public function testAFightStartsWithTheEnemyAtFullHealthAndItsContactLine(): void
    {
        $dice = new ScriptedDice(1234);
        $fight = $this->combat($dice)->start(self::grunt(), self::player(), self::AT);

        self::assertSame('grunt', $fight->enemyId);
        self::assertSame(20, $fight->enemyHealth);
        self::assertSame(0, $fight->round);
        self::assertSame(FightStatus::Open, $fight->status);
        self::assertSame(1234, $fight->seed);
        self::assertSame(Setup::None, $fight->setup);
        self::assertSame([[LogLine::Contact, 0, 100]], self::lines($fight));
        self::assertSame(self::AT, $fight->log[0]->at);
        self::assertSame([[0, Combat::SEED_MAX]], $dice->asked, 'One roll, for the seed.');
    }

    public function testAttackHitsThenTheEnemyAnswers(): void
    {
        $dice = new ScriptedDice(90, 100, 76, 100);
        $result = $this->play($dice, Move::Attack);

        self::assertSame(10, $result->fight->enemyHealth);
        self::assertSame(94, $result->player->health);
        self::assertSame(1, $result->fight->round);
        self::assertSame([[LogLine::AttackHit, 1, 100, 10], [LogLine::EnemyAttack, 1, 94, 6]], self::lines($result->fight, 1));
        self::assertSame([[1, 100], [80, 120], [1, 100], [80, 120]], $dice->asked, 'To hit, swing, then the same for the enemy.');
    }

    public function testAVeteransHitsDoALittleMoreDamage(): void
    {
        // 10 percent more: 10 at a swing of 100 becomes 11, and 12 at 120 becomes 13.2, so 13.
        $veteran = new Fighter(100, 100, 0, 10, 5, 1, 10);

        self::assertSame(9, $this->play(new ScriptedDice(90, 100, 77), Move::Attack, $veteran)->fight->enemyHealth);
        self::assertSame(7, $this->play(new ScriptedDice(90, 120, 77), Move::Attack, $veteran)->fight->enemyHealth);
        self::assertSame(10, $this->play(new ScriptedDice(90, 100, 77), Move::Attack)->fight->enemyHealth, 'Anyone else hits for 10.');
    }

    public function testAFirefighterTakesALittleLessDamage(): void
    {
        // 25 percent less: the enemy's 6 at a swing of 100 (6.4) becomes 4.8, so 5.
        $firefighter = new Fighter(100, 100, 0, 10, 5, 1, 0, 25);

        self::assertSame(95, $this->play(new ScriptedDice(91, 76, 100), Move::Attack, $firefighter)->player->health);
        self::assertSame(94, $this->play(new ScriptedDice(91, 76, 100), Move::Attack)->player->health, 'Anyone else takes 6.');
    }

    public function testTheEnemyGrowsToThePlayersLevelAndKeepsItsNumbersForTheFight(): void
    {
        $combat = new Combat(CombatRulesTest::small([2 => new EnemyGrowth(125, 125), 3 => new EnemyGrowth(150, 150)]), new ScriptedDice(1234));
        $player = new Fighter(100, 100, 0, 10, 5, 3);
        $fight = $combat->start(self::grunt(), $player, self::AT);

        self::assertSame(30, $fight->enemyHealth, '20, grown to 150 percent at level 3.');
        self::assertSame([30, 12, 0], [$fight->enemy->health, $fight->enemy->attack, $fight->enemy->defense], 'Defense stays put.');

        $stored = Fight::fromJson($fight->toJson());
        self::assertSame([30, 12, 0], [$stored->enemy->health, $stored->enemy->attack, $stored->enemy->defense], 'A level-up mid-fight changes nothing.');
    }

    public function testACopRollsToMoveFirstWhenTheFightStarts(): void
    {
        // The cop's share is 25 here: 25 or less moves first.
        $dice = new ScriptedDice(1234, 25);
        $first = $this->combat($dice)->start(self::grunt(), self::cop(), self::AT);

        self::assertTrue($first->firstMove);
        self::assertSame([[LogLine::Contact, 0, 100], [LogLine::CopFirst, 0, 100]], self::lines($first), "The cop's line follows the contact line.");
        self::assertSame([[0, Combat::SEED_MAX], [1, 100]], $dice->asked, 'The seed, then the roll to move first.');
        self::assertCount(1, $first->log, "Only the first move is stored, not the cop's line.");
        self::assertStringNotContainsString('cop_first', $first->toJson(), "So a release that doesn't know the line can still read the fight.");

        $not = $this->combat(new ScriptedDice(1234, 26))->start(self::grunt(), self::cop(), self::AT);
        self::assertFalse($not->firstMove);
        self::assertSame([[LogLine::Contact, 0, 100]], self::lines($not));
    }

    public function testOnlyACopRollsToMoveFirst(): void
    {
        $dice = new ScriptedDice(1234);
        $fight = $this->combat($dice)->start(self::grunt(), self::player(), self::AT);

        self::assertFalse($fight->firstMove);
        self::assertSame(0, $dice->left(), 'No roll to move first.');
    }

    public function testWhenTheCopMovesFirstTheEnemyDoesNotActInRoundOne(): void
    {
        // Round 1: the cop hits for 10 and the enemy waits. Round 2: the enemy answers as always.
        $dice = new ScriptedDice(90, 100, 91, 76, 100);
        $combat = $this->combat($dice);
        $first = $combat->play(self::copFight(), Move::Attack, self::cop(), self::AT);

        self::assertSame(10, $first->fight->enemyHealth);
        self::assertSame(100, $first->player->health);
        self::assertSame([[LogLine::AttackHit, 1, 100, 10]], self::lines($first->fight, 1), 'No answer from the enemy.');

        $second = $combat->play($first->fight, Move::Attack, $first->player, self::AT);
        self::assertSame(94, $second->player->health);
        self::assertSame([[LogLine::AttackMiss, 2, 100], [LogLine::EnemyAttack, 2, 94, 6]], self::lines($second->fight, 2));
        self::assertSame(0, $dice->left());
    }

    public function testWhenTheCopMovesFirstEveryMoveGetsRoundOneFree(): void
    {
        $aim = $this->combat(new ScriptedDice())->play(self::copFight(), Move::Aim, self::cop(), self::AT);
        self::assertSame([[LogLine::Aim, 1, 100]], self::lines($aim->fight, 1));
        self::assertTrue($aim->fight->aimed());

        $cover = $this->combat(new ScriptedDice())->play(self::copFight(), Move::TakeCover, self::cop(), self::AT);
        self::assertSame([[LogLine::TakeCover, 1, 100]], self::lines($cover->fight, 1));
        self::assertTrue($cover->fight->steady());

        $bandage = $this->combat(new ScriptedDice())->play(self::copFight(self::cop(50, 30)), Move::Bandage, self::cop(50, 30), self::AT);
        self::assertSame(65, $bandage->player->health, 'Healed, and not hit.');
        self::assertSame([[LogLine::Bandage, 1, 65]], self::lines($bandage->fight, 1));
    }

    public function testWhenTheCopMovesFirstAFallBackGetsAwayWithoutARoll(): void
    {
        // Only the enemy's hit stops a fall back, and it doesn't act in round one.
        $result = $this->combat(new ScriptedDice())->play(self::copFight(), Move::FallBack, self::cop(), self::AT);

        self::assertSame(FightStatus::FellBack, $result->fight->status);
        self::assertSame([[LogLine::FallBack, 1, 100]], self::lines($result->fight, 1));
    }

    public function testWhenTheCopMovesFirstFightItOutStartsWithAFreeRound(): void
    {
        // Round 1: hit for 10, no answer. Round 2: hit for 10, and it is down.
        $result = $this->combat(new ScriptedDice(1, 100, 1, 100))->play(self::copFight(), Move::FightItOut, self::cop(), self::AT);

        self::assertSame(FightStatus::Won, $result->fight->status);
        self::assertSame(100, $result->player->health);
        self::assertSame([
            [LogLine::FightItOut, 1, 100],
            [LogLine::AttackHit, 1, 100, 10],
            [LogLine::AttackHit, 2, 100, 10],
            [LogLine::Down, 2, 100],
            [LogLine::Win, 2, 100],
        ], self::lines($result->fight, 1));
    }

    public function testAttackCanMissAndSoCanTheEnemy(): void
    {
        $dice = new ScriptedDice(91, 77);
        $result = $this->play($dice, Move::Attack);

        self::assertSame(20, $result->fight->enemyHealth);
        self::assertSame(100, $result->player->health);
        self::assertSame([[LogLine::AttackMiss, 1, 100], [LogLine::EnemyMiss, 1, 100]], self::lines($result->fight, 1));
        self::assertSame([[1, 100], [1, 100]], $dice->asked, 'No swing without a hit.');
    }

    public function testAimMakesTheNextAttackHitMoreOftenAndHarder(): void
    {
        // Aim: the enemy misses. Then the aimed shot: 95 hits (90 would be the plain limit).
        $dice = new ScriptedDice(77, 95, 100, 77);
        $combat = $this->combat($dice);
        $aimed = $combat->play(self::fight(), Move::Aim, self::player(), self::AT);

        self::assertTrue($aimed->fight->aimed());
        self::assertSame(20, $aimed->fight->enemyHealth, 'No hit while aiming.');
        self::assertSame([[LogLine::Aim, 1, 100], [LogLine::EnemyMiss, 1, 100]], self::lines($aimed->fight, 1));

        $shot = $combat->play($aimed->fight, Move::Attack, $aimed->player, self::AT);

        self::assertSame(5, $shot->fight->enemyHealth, '10 and half again: 15.');
        self::assertSame(Setup::None, $shot->fight->setup, 'The bonus is spent.');
        self::assertSame([[LogLine::AimedShotHit, 2, 100, 15], [LogLine::EnemyMiss, 2, 100]], self::lines($shot->fight, 2));
    }

    public function testAScopeMakesAnAimedShotHitHarder(): void
    {
        // A scope adding 50: the aimed shot does 100 percent more, 20 in place of 15.
        $scoped = new Fighter(100, 100, 0, 10, 5, aimDamageBonus: 50);
        $dice = new ScriptedDice(77, 95, 100);
        $combat = $this->combat($dice);
        $aimed = $combat->play(self::fight($scoped), Move::Aim, $scoped, self::AT);
        $shot = $combat->play($aimed->fight, Move::Attack, $aimed->player, self::AT);

        self::assertSame(0, $shot->fight->enemyHealth, '10 and twice as much: 20, the grunt\'s whole health.');
        self::assertSame([[LogLine::AimedShotHit, 2, 100, 20], [LogLine::Down, 2, 100], [LogLine::Win, 2, 100]], self::lines($shot->fight, 2));
        self::assertSame(0, $dice->left());
    }

    public function testAScopeDoesNothingForAPlainAttack(): void
    {
        $scoped = new Fighter(100, 100, 0, 10, 5, aimDamageBonus: 50);
        $result = $this->play(new ScriptedDice(1, 100, 77), Move::Attack, $scoped);

        self::assertSame(10, $result->fight->enemyHealth, 'The plain 10.');
    }

    public function testATraumaKitMakesABandageHealMore(): void
    {
        // A trauma kit adding 2: a bandage heals 17 percent of full health in place of 15.
        $kitted = new Fighter(50, 100, 30, 10, 5, bandageHealBonus: 2);
        $result = $this->play(new ScriptedDice(1, 100), Move::Bandage, $kitted);

        self::assertSame(61, $result->player->health, '50 + 17, then hit for 6.');
        self::assertSame(10, $result->player->supplies, 'For the same 20 supplies.');
        self::assertSame(['hp' => 67, 'heal' => 17, 'cost' => 20], $result->fight->log[1]->values());
    }

    public function testAnAimedShotCanStillMiss(): void
    {
        $dice = new ScriptedDice(77, 96, 77);
        $combat = $this->combat($dice);
        $aimed = $combat->play(self::fight(), Move::Aim, self::player(), self::AT);
        $shot = $combat->play($aimed->fight, Move::Attack, $aimed->player, self::AT);

        self::assertSame(LogLine::AimedShotMiss, $shot->fight->log[3]->line);
        self::assertSame(Setup::None, $shot->fight->setup);
    }

    public function testTheAimBonusIsLostIfTheNextMoveIsNotAttack(): void
    {
        // Aim, then bandage (the enemy misses both), then a plain Attack: 91 misses.
        $dice = new ScriptedDice(77, 77, 91, 77);
        $combat = $this->combat($dice);
        $aimed = $combat->play(self::fight(self::player(50, 30)), Move::Aim, self::player(50, 30), self::AT);
        $bandaged = $combat->play($aimed->fight, Move::Bandage, $aimed->player, self::AT);

        self::assertSame(Setup::None, $bandaged->fight->setup);

        $attack = $combat->play($bandaged->fight, Move::Attack, $bandaged->player, self::AT);
        self::assertSame(LogLine::AttackMiss, self::lines($attack->fight, 3)[0][0], 'A plain miss, not an aimed one.');
    }

    public function testTakeCoverBlocksMostOfTheEnemysHit(): void
    {
        // Against cover the enemy needs 40 or less, the least it can, and hits for 3 instead of 6.
        $missed = $this->play(new ScriptedDice(41), Move::TakeCover);
        self::assertSame([[LogLine::TakeCover, 1, 100], [LogLine::EnemyMiss, 1, 100]], self::lines($missed->fight, 1));

        $hit = $this->play(new ScriptedDice(40, 100), Move::TakeCover);
        self::assertSame(97, $hit->player->health);
        self::assertSame([[LogLine::TakeCover, 1, 100], [LogLine::CoverHit, 1, 97, 3]], self::lines($hit->fight, 1));
        self::assertSame(20, $hit->fight->enemyHealth, 'No hit on the enemy while in cover.');

        // The hardest swing: 3 against cover, 8 in the open.
        self::assertSame(97, $this->play(new ScriptedDice(40, 120), Move::TakeCover)->player->health);
        self::assertSame(92, $this->play(new ScriptedDice(91, 76, 120), Move::Attack)->player->health);
    }

    public function testTakeCoverSteadiesTheNextAttack(): void
    {
        // Cover: the enemy misses. Then the steady shot: 94 hits (90 would be the plain limit),
        // for a fifth more, 12. It logs as a plain hit.
        $dice = new ScriptedDice(41, 94, 100, 77);
        $combat = $this->combat($dice);
        $cover = $combat->play(self::fight(), Move::TakeCover, self::player(), self::AT);

        self::assertTrue($cover->fight->steady());
        self::assertFalse($cover->fight->aimed());

        $shot = $combat->play($cover->fight, Move::Attack, $cover->player, self::AT);
        self::assertSame(8, $shot->fight->enemyHealth);
        self::assertSame([[LogLine::AttackHit, 2, 100, 12], [LogLine::EnemyMiss, 2, 100]], self::lines($shot->fight, 2));
        self::assertSame(Setup::None, $shot->fight->setup, 'The bonus is spent.');
        self::assertSame(0, $dice->left());

        $plain = $this->play(new ScriptedDice(94, 77), Move::Attack);
        self::assertSame(LogLine::AttackMiss, $plain->fight->log[1]->line, 'Without cover, 94 misses.');
    }

    public function testAScopeAddsNothingToASteadyShot(): void
    {
        $scoped = new Fighter(100, 100, 0, 10, 5, aimDamageBonus: 50);
        $combat = $this->combat(new ScriptedDice(41, 1, 100, 77));
        $cover = $combat->play(self::fight($scoped), Move::TakeCover, $scoped, self::AT);
        $shot = $combat->play($cover->fight, Move::Attack, $cover->player, self::AT);

        self::assertSame(8, $shot->fight->enemyHealth, 'The steady 12, not more.');
    }

    public function testTheSteadyBonusIsLostIfTheNextMoveIsNotAttack(): void
    {
        // Cover, then bandage (the enemy misses both), then a plain Attack: 91 misses.
        $dice = new ScriptedDice(41, 77, 91, 77);
        $combat = $this->combat($dice);
        $cover = $combat->play(self::fight(self::player(50, 30)), Move::TakeCover, self::player(50, 30), self::AT);
        $bandaged = $combat->play($cover->fight, Move::Bandage, $cover->player, self::AT);

        self::assertSame(Setup::None, $bandaged->fight->setup);
        $attack = $combat->play($bandaged->fight, Move::Attack, $bandaged->player, self::AT);
        self::assertSame(LogLine::AttackMiss, self::lines($attack->fight, 3)[0][0], 'A plain miss: 91 would hit a steady shot.');

        // A failed fall back loses it too.
        $combat = $this->combat(new ScriptedDice(41, 61, 100));
        $cover = $combat->play(self::fight(), Move::TakeCover, self::player(), self::AT);
        self::assertSame(Setup::None, $combat->play($cover->fight, Move::FallBack, $cover->player, self::AT)->fight->setup);
    }

    public function testCoverReplacesAnAim(): void
    {
        // Aim, then take cover (the enemy misses both). The shot is steady, not aimed: 12, not 15.
        $dice = new ScriptedDice(77, 41, 91, 100, 77);
        $combat = $this->combat($dice);
        $aimed = $combat->play(self::fight(), Move::Aim, self::player(), self::AT);
        $cover = $combat->play($aimed->fight, Move::TakeCover, $aimed->player, self::AT);

        self::assertSame(Setup::Steady, $cover->fight->setup, 'Aim and cover don\'t stack.');

        $shot = $combat->play($cover->fight, Move::Attack, $cover->player, self::AT);
        self::assertSame([[LogLine::AttackHit, 3, 100, 12], [LogLine::EnemyMiss, 3, 100]], self::lines($shot->fight, 3));
    }

    public function testAimReplacesASteadyShot(): void
    {
        // Take cover, then aim (the enemy misses both). The shot is aimed: 95 hits, for 15.
        $dice = new ScriptedDice(41, 77, 95, 100, 77);
        $combat = $this->combat($dice);
        $cover = $combat->play(self::fight(), Move::TakeCover, self::player(), self::AT);
        $aimed = $combat->play($cover->fight, Move::Aim, $cover->player, self::AT);

        self::assertSame(Setup::Aimed, $aimed->fight->setup);

        $shot = $combat->play($aimed->fight, Move::Attack, $aimed->player, self::AT);
        self::assertSame([[LogLine::AimedShotHit, 3, 100, 15], [LogLine::EnemyMiss, 3, 100]], self::lines($shot->fight, 3));
    }

    public function testFightItOutsFirstAttackTakesTheSetup(): void
    {
        // Take cover, then Fight it out: a steady shot first, 94 hitting for 12, then plain
        // shots, 1 hitting for 8 at a swing of 80. The grunt's 20 is gone in two.
        $dice = new ScriptedDice(41, 94, 100, 77, 1, 80);
        $combat = $this->combat($dice);
        $cover = $combat->play(self::fight(), Move::TakeCover, self::player(), self::AT);
        $result = $combat->play($cover->fight, Move::FightItOut, $cover->player, self::AT);

        self::assertSame(FightStatus::Won, $result->fight->status);
        self::assertSame([
            [LogLine::FightItOut, 2, 100],
            [LogLine::AttackHit, 2, 100, 12],
            [LogLine::EnemyMiss, 2, 100],
            [LogLine::AttackHit, 3, 100, 8],
            [LogLine::Down, 3, 100],
            [LogLine::Win, 3, 100],
        ], self::lines($result->fight, 2));
        self::assertSame(0, $dice->left());

        // After Aim, Fight it out's first shot is the aimed one: 95 hits, for 15.
        $combat = $this->combat(new ScriptedDice(77, 95, 100, 77, 1, 80));
        $aimed = $combat->play(self::fight(), Move::Aim, self::player(), self::AT);
        $result = $combat->play($aimed->fight, Move::FightItOut, $aimed->player, self::AT);
        self::assertSame([LogLine::FightItOut, LogLine::AimedShotHit, LogLine::EnemyMiss, LogLine::AttackHit, LogLine::Down, LogLine::Win], array_column(self::lines($result->fight, 2), 0));
    }

    public function testBandageSpendsSuppliesToHealAndTheEnemyStillAnswers(): void
    {
        $result = $this->play(new ScriptedDice(1, 100), Move::Bandage, self::player(50, 30));

        self::assertSame(59, $result->player->health, '50 + 15, then hit for 6.');
        self::assertSame(10, $result->player->supplies);
        self::assertSame([[LogLine::Bandage, 1, 65], [LogLine::EnemyAttack, 1, 59, 6]], self::lines($result->fight, 1));
        self::assertSame(['hp' => 65, 'heal' => 15, 'cost' => 20], $result->fight->log[1]->values());
    }

    public function testBandageNeverHealsPastFullHealth(): void
    {
        $result = $this->play(new ScriptedDice(77), Move::Bandage, self::player(95, 30));

        self::assertSame(100, $result->player->health);
        self::assertSame(['hp' => 100, 'heal' => 5, 'cost' => 20], $result->fight->log[1]->values());
    }

    public function testBandageWithTooFewSuppliesHealsNothing(): void
    {
        $result = $this->play(new ScriptedDice(1, 100), Move::Bandage, self::player(50, 19));

        self::assertSame(44, $result->player->health, 'No heal, and the enemy still gets its turn.');
        self::assertSame(19, $result->player->supplies, 'Nothing spent.');
        self::assertSame([[LogLine::BandageEmpty, 1, 50], [LogLine::EnemyAttack, 1, 44, 6]], self::lines($result->fight, 1));
        self::assertSame(['hp' => 50, 'cost' => 20], $result->fight->log[1]->values());
    }

    public function testBandageAtFullHealthIsNotAMove(): void
    {
        $combat = $this->combat(new ScriptedDice());

        self::assertFalse($combat->allows(self::fight(), Move::Bandage, self::player(100, 50)));
        self::assertTrue($combat->allows(self::fight(), Move::Bandage, self::player(99, 0)), 'Too few supplies is still a move.');

        $this->expectException(\InvalidArgumentException::class);
        $combat->play(self::fight(), Move::Bandage, self::player(100, 50), self::AT);
    }

    public function testFallBackCanGetAway(): void
    {
        $dice = new ScriptedDice(60);
        $result = $this->play($dice, Move::FallBack);

        self::assertSame(FightStatus::FellBack, $result->fight->status);
        self::assertSame(100, $result->player->health);
        self::assertSame([[LogLine::FallBack, 1, 100]], self::lines($result->fight, 1));
        self::assertSame([[1, 100]], $dice->asked, 'The enemy gets no turn.');
        self::assertFalse($this->combat(new ScriptedDice())->allows($result->fight, Move::Attack, $result->player), 'The fight is over.');
    }

    public function testAFailedFallBackGivesTheEnemyAHitThatCannotMiss(): void
    {
        $dice = new ScriptedDice(61, 120);
        $result = $this->play($dice, Move::FallBack);

        self::assertSame(FightStatus::Open, $result->fight->status, 'The fight goes on.');
        self::assertSame(92, $result->player->health);
        self::assertSame([[LogLine::FallBackCaught, 1, 92, 8]], self::lines($result->fight, 1));
        self::assertSame([[1, 100], [80, 120]], $dice->asked, 'No roll to hit: only the swing.');
    }

    public function testTheEnemyGoesDownAtZeroHealth(): void
    {
        $dice = new ScriptedDice(1, 120, 77, 1, 100);
        $combat = $this->combat($dice);
        $first = $combat->play(self::fight(), Move::Attack, self::player(), self::AT);
        $second = $combat->play($first->fight, Move::Attack, $first->player, self::AT);

        self::assertSame(FightStatus::Won, $second->fight->status);
        self::assertSame(0, $second->fight->enemyHealth, 'Never below 0.');
        self::assertSame([[LogLine::AttackHit, 2, 100, 10], [LogLine::Down, 2, 100], [LogLine::Win, 2, 100]], self::lines($second->fight, 2));
        self::assertSame(0, $dice->left(), 'The enemy gets no answer once it is down.');
        self::assertFalse($combat->allows($second->fight, Move::Attack, $second->player));
    }

    public function testThePlayerLosesAtZeroHealth(): void
    {
        $result = $this->play(new ScriptedDice(91, 1, 120), Move::Attack, self::player(5, 0));

        self::assertSame(FightStatus::Lost, $result->fight->status);
        self::assertSame(0, $result->player->health, 'Never below 0.');
        self::assertSame([[LogLine::AttackMiss, 1, 5], [LogLine::EnemyAttack, 1, 0, 8], [LogLine::Lose, 1, 0]], self::lines($result->fight, 1));
    }

    public function testTheLowHealthLineShowsOnceWhenHealthDropsUnderIt(): void
    {
        $dice = new ScriptedDice(91, 1, 100, 91, 1, 100);
        $combat = $this->combat($dice);
        $first = $combat->play(self::fight(), Move::Attack, self::player(35, 0), self::AT);
        $second = $combat->play($first->fight, Move::Attack, $first->player, self::AT);

        self::assertSame([[LogLine::AttackMiss, 1, 35], [LogLine::EnemyAttack, 1, 29, 6], [LogLine::LowHealth, 1, 29]], self::lines($first->fight, 1));
        self::assertSame([[LogLine::AttackMiss, 2, 29], [LogLine::EnemyAttack, 2, 23, 6]], self::lines($second->fight, 2), 'Not again while still under it.');
    }

    public function testFightItOutAttacksUntilTheFightEnds(): void
    {
        // Round 1: hit for 10, the enemy hits for 6. Round 2: hit for 10, and it is down.
        $dice = new ScriptedDice(1, 100, 1, 100, 1, 100);
        $result = $this->play($dice, Move::FightItOut);

        self::assertSame(FightStatus::Won, $result->fight->status);
        self::assertSame(2, $result->fight->round);
        self::assertSame([
            [LogLine::Contact, 0, 100],
            [LogLine::FightItOut, 1, 100],
            [LogLine::AttackHit, 1, 100, 10],
            [LogLine::EnemyAttack, 1, 94, 6],
            [LogLine::AttackHit, 2, 94, 10],
            [LogLine::Down, 2, 94],
            [LogLine::Win, 2, 94],
        ], self::lines($result->fight));
    }

    public function testFightItOutNeverBandagesOrFallsBack(): void
    {
        // Low on health with plenty of supplies, it still attacks, misses, and loses.
        $result = $this->play(new ScriptedDice(91, 1, 120), Move::FightItOut, self::player(8, 100));

        self::assertSame(FightStatus::Lost, $result->fight->status);
        self::assertSame(100, $result->player->supplies, 'No bandage.');
        self::assertSame([LogLine::FightItOut, LogLine::AttackMiss, LogLine::EnemyAttack, LogLine::Lose], array_column(self::lines($result->fight, 1), 0));
    }

    public function testAFightSurvivesTheTripThroughTheDatabase(): void
    {
        $dice = new ScriptedDice(90, 100, 76, 100, 77);
        $combat = $this->combat($dice);
        $first = $combat->play(self::fight(), Move::Attack, self::player(), self::AT);
        $second = $combat->play($first->fight, Move::Aim, $first->player, self::AT);

        $copy = Fight::fromJson($second->fight->toJson());

        self::assertSame($second->fight->toArray(), $copy->toArray());
        self::assertTrue($copy->aimed());
    }

    public function testASteadyShotIsKeptWithTheFight(): void
    {
        $cover = $this->combat(new ScriptedDice(41))->play(self::fight(), Move::TakeCover, self::player(), self::AT);
        $data = $cover->fight->toArray();

        self::assertSame([false, true], [$data['aimed'], $data['steady']], 'Two flags: a release from before the steady shot reads aimed.');
        $copy = Fight::fromJson($cover->fight->toJson());
        self::assertSame(Setup::Steady, $copy->setup);
        self::assertSame($data, $copy->toArray());
    }

    public function testAFightStoredBeforeTheSteadyShotExistedIsNotSteady(): void
    {
        $data = self::fight()->toArray();
        unset($data['steady']);
        self::assertSame(Setup::None, Fight::fromJson(json_encode($data, JSON_THROW_ON_ERROR))->setup);

        $data['aimed'] = true;
        self::assertSame(Setup::Aimed, Fight::fromJson(json_encode($data, JSON_THROW_ON_ERROR))->setup);
    }

    public function testAFightBothAimedAndSteadyIsRefused(): void
    {
        $data = self::fight()->toArray();
        $data['aimed'] = true;
        $data['steady'] = true;

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('A stored fight is both aimed and steady.');
        Fight::fromJson(json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function testAFightWithABrokenSteadyIsRefused(): void
    {
        $data = self::fight()->toArray();
        $data['steady'] = 1;

        $this->expectException(\UnexpectedValueException::class);
        Fight::fromJson(json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function testTheFirstMoveIsKeptWithTheFight(): void
    {
        $fight = self::copFight();
        $copy = Fight::fromJson($fight->toJson());

        self::assertTrue($copy->firstMove, 'A reload never rolls again.');
        self::assertSame($fight->toArray(), $copy->toArray());

        $dice = new ScriptedDice(91);
        $played = $this->combat($dice)->play($copy, Move::Attack, self::cop(), self::AT);
        self::assertTrue($played->fight->firstMove, 'It stays with the fight after round one.');
        self::assertSame([[LogLine::AttackMiss, 1, 100]], self::lines($played->fight, 1), 'The enemy still waits in round one.');
        self::assertSame(0, $dice->left());
    }

    public function testAFightStoredBeforeTheFirstMoveExistedHasNone(): void
    {
        $data = self::fight()->toArray();
        unset($data['first_move']);
        $json = json_encode($data, JSON_THROW_ON_ERROR);

        self::assertFalse(Fight::fromJson($json)->firstMove);
    }

    public function testAFightWithBrokenStoredDataIsRefused(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        Fight::fromJson('{"enemy": "grunt", "round": "two"}');
    }

    public function testAFightWithABrokenFirstMoveIsRefused(): void
    {
        $data = self::fight()->toArray();
        $data['first_move'] = 'yes';

        $this->expectException(\UnexpectedValueException::class);
        Fight::fromJson(json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function combat(ScriptedDice $dice): Combat
    {
        return new Combat(CombatRulesTest::small(), $dice);
    }

    /**
     * One move on a fresh fight. The script holds only the move's rolls.
     */
    private function play(ScriptedDice $dice, Move $move, ?Fighter $player = null): MoveResult
    {
        $player ??= self::player();

        return $this->combat($dice)->play(self::fight($player), $move, $player, self::AT);
    }

    private static function fight(?Fighter $player = null): Fight
    {
        return (new Combat(CombatRulesTest::small(), new ScriptedDice(1234)))->start(self::grunt(), $player ?? self::player(), self::AT);
    }

    private static function player(int $health = 100, int $supplies = 0): Fighter
    {
        return CombatRulesTest::smallPlayer($health, $supplies);
    }

    /**
     * The player for small() as a cop who moves first in 25 percent of fights.
     */
    private static function cop(int $health = 100, int $supplies = 0): Fighter
    {
        return new Fighter($health, 100, $supplies, 10, 5, 1, 0, 0, 25);
    }

    /**
     * A fresh fight the cop moves first in.
     */
    private static function copFight(?Fighter $cop = null): Fight
    {
        return (new Combat(CombatRulesTest::small(), new ScriptedDice(1234, 1)))->start(self::grunt(), $cop ?? self::cop(), self::AT);
    }

    private static function grunt(): Enemy
    {
        return new Enemy('grunt', Faction::Russia, Role::Rifleman);
    }

    /**
     * The log the player reads as [line, round, hp] or [line, round, hp, dmg], from round $from on.
     *
     * @return list<array<int, LogLine|int>>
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
