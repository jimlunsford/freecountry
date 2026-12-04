<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\View;

use FreeCountry\Game\Patrol\LevelUp;
use FreeCountry\View\PatrolText;
use PHPUnit\Framework\TestCase;

/**
 * Which level-up line goes under the banner: the lines rotate, so a player never sees the same
 * one twice in a row.
 */
final class PatrolTextTest extends TestCase
{
    public function testEachLevelUpTakesTheNextLine(): void
    {
        $picks = [];
        for ($to = 2; $to <= 10; $to++) {
            $picks[] = PatrolText::levelUpPick(7, new LevelUp($to - 1, $to), 8);
        }

        self::assertSame([1, 2, 3, 4, 5, 6, 7, 0, 1], $picks, 'Player 7 starts at line 7 + 2, wrapped.');
    }

    public function testNoTwoLevelUpsInARowShareALineWhateverTheCount(): void
    {
        foreach ([2, 3, 4, 8] as $count) {
            foreach ([1, 2, 99] as $playerId) {
                $before = null;
                for ($to = 2; $to <= 10; $to++) {
                    $pick = PatrolText::levelUpPick($playerId, new LevelUp($to - 1, $to), $count);
                    self::assertGreaterThanOrEqual(0, $pick);
                    self::assertLessThan($count, $pick);
                    self::assertNotSame($before, $pick, sprintf('%d lines, player %d, level %d.', $count, $playerId, $to));
                    $before = $pick;
                }
            }
        }
    }

    public function testDifferentPlayersStartOnDifferentLines(): void
    {
        $first = new LevelUp(1, 2);

        self::assertNotSame(PatrolText::levelUpPick(1, $first, 8), PatrolText::levelUpPick(2, $first, 8));
    }

    public function testAWinThatCrossesTwoMarksStillTakesANewLine(): void
    {
        foreach ([2, 3, 4, 8] as $count) {
            // Level 2's banner, then one win from 2 to 4.
            $before = PatrolText::levelUpPick(5, new LevelUp(1, 2), $count);
            $jump = PatrolText::levelUpPick(5, new LevelUp(2, 4), $count);

            self::assertNotSame($before, $jump, $count . ' lines.');
        }
    }

    public function testOneLineIsAlwaysThatLine(): void
    {
        self::assertSame(0, PatrolText::levelUpPick(5, new LevelUp(1, 2), 1));
        self::assertSame(0, PatrolText::levelUpPick(5, new LevelUp(2, 3), 1));
    }

    public function testNoLinesIsAMistake(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        PatrolText::levelUpPick(5, new LevelUp(1, 2), 0);
    }

    public function testALevelUpGoesUp(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A level-up goes up: 3 to 3.');

        new LevelUp(3, 3);
    }
}
