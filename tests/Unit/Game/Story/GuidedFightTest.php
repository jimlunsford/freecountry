<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Story;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\LogEntry;
use FreeCountry\Game\Combat\LogLine;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Story\GuidedFight;
use FreeCountry\Game\Story\StoryRules;
use PHPUnit\Framework\TestCase;

/**
 * Invasion night's guided fight (decision 55): it asks for each move in order, Attack twice, plays
 * only the move it asks for, never rolls, and can't be lost. The numbers are the story section's
 * night numbers in config/balance.php. The recon scout has 24 health at level 1.
 */
final class GuidedFightTest extends TestCase
{
    private const CONFIG = __DIR__ . '/../../../../config';

    private const AT = 1796310000;

    public function testItAsksForEachMoveInOrderWithAttackTwice(): void
    {
        $guided = self::guided();
        $fight = self::start($guided, 1, 100);

        $asked = [];
        while (($move = $guided->asks($fight)) !== null) {
            $asked[] = $move;
            $fight = $guided->play($fight, $move, 100, self::AT);
        }

        self::assertSame([Move::Attack, Move::TakeCover, Move::Bandage, Move::Aim, Move::Attack], $asked);
        self::assertSame(FightStatus::Won, $fight->status);
        self::assertSame(0, $fight->enemyHealth);
        self::assertSame(5, $fight->round);
    }

    public function testTheScriptPlaysTheSameEveryTime(): void
    {
        $fight = self::play(self::guided(), 1, 100);

        self::assertEquals($fight, self::play(self::guided(), 1, 100), 'Nothing is rolled.');
        self::assertSame(
            [
                [LogLine::Contact, 0, 100, null],
                [LogLine::AttackHit, 1, 100, 10],
                [LogLine::EnemyAttack, 1, 80, 20],
                [LogLine::TakeCover, 2, 80, null],
                [LogLine::CoverHit, 2, 75, 5],
                [LogLine::Bandage, 3, 100, null],
                [LogLine::EnemyMiss, 3, 100, null],
                [LogLine::Aim, 4, 100, null],
                [LogLine::EnemyMiss, 4, 100, null],
                [LogLine::AimedShotHit, 5, 100, 14],
                [LogLine::Down, 5, 100, null],
            ],
            array_map(static fn (LogEntry $entry): array => [$entry->line, $entry->round, $entry->hp, $entry->dmg], $fight->log),
            'Attack takes 40 percent of 24, the answer 20 percent of 100, the cover hit 5, Bandage puts the player back to full, and the aimed shot finishes the scout.',
        );
        self::assertSame([25, 0], [$fight->log[5]->heal, $fight->log[5]->cost], 'The soldier\'s bandage costs nothing.');
    }

    public function testOnlyTheMoveItAsksForPlays(): void
    {
        $guided = self::guided();
        $fight = self::start($guided, 1, 100);

        foreach ([Move::Aim, Move::TakeCover, Move::Bandage, Move::FallBack, Move::FightItOut] as $move) {
            try {
                $guided->play($fight, $move, 100, self::AT);
                self::fail($move->value . ' should wait.');
            } catch (\InvalidArgumentException $exception) {
                self::assertStringContainsString('asks for Attack', $exception->getMessage());
            }
        }

        $won = self::play($guided, 1, 100);
        self::assertNull($guided->asks($won), 'Nothing more once it is won.');
        $this->expectException(\InvalidArgumentException::class);
        $guided->play($won, Move::Attack, 100, self::AT);
    }

    public function testItCantBeLostAtAnyLevelOrHealth(): void
    {
        $guided = self::guided();
        foreach ([1, 4, 7, 10] as $level) {
            foreach ([1, 2, 4, 30, 100, 250] as $health) {
                $fight = self::play($guided, $level, $health);

                self::assertSame(FightStatus::Won, $fight->status, sprintf('Level %d, health %d.', $level, $health));
                self::assertSame(Setup::None, $fight->setup);
                foreach ($fight->log as $entry) {
                    self::assertGreaterThanOrEqual(1, $entry->hp, sprintf('Level %d, health %d: never below 1.', $level, $health));
                    self::assertLessThanOrEqual($health, $entry->hp);
                }
                self::assertSame($health, GuidedFight::health($fight), 'It ends at full health.');
            }
        }
    }

    public function testTheEnemyGrowsToThePlayersLevel(): void
    {
        $guided = self::guided();
        $rules = CombatRules::fromBalance(Balance::load(self::CONFIG . '/balance.php'));
        $scout = Catalog::load(self::CONFIG)->enemy('recon-scout');

        $fight = self::start($guided, 6, 100);

        self::assertSame('recon-scout', $fight->enemyId);
        self::assertEquals($rules->enemy($scout->role, 6), $fight->enemy);
        self::assertSame($fight->enemy->health, $fight->enemyHealth);
        self::assertSame([LogLine::Contact, 100], [$fight->log[0]->line, $fight->log[0]->hp]);
    }

    private static function guided(): GuidedFight
    {
        $balance = Balance::load(self::CONFIG . '/balance.php');
        $book = Catalog::load(self::CONFIG)->story();
        self::assertNotNull($book->night);

        return GuidedFight::from($book->night, StoryRules::fromBalance($balance, $book), CombatRules::fromBalance($balance));
    }

    private static function start(GuidedFight $guided, int $level, int $health): Fight
    {
        return $guided->start(Catalog::load(self::CONFIG)->enemy('recon-scout'), $level, $health, 7, self::AT);
    }

    /**
     * The whole fight, each move as it asks.
     */
    private static function play(GuidedFight $guided, int $level, int $health): Fight
    {
        $fight = self::start($guided, $level, $health);
        while (($move = $guided->asks($fight)) !== null) {
            $fight = $guided->play($fight, $move, $health, self::AT);
        }

        return $fight;
    }
}
