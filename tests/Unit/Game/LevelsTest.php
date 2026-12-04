<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Growth;
use FreeCountry\Game\Levels;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

/**
 * Levels from XP: the XP table in config/balance.php, the level each amount of XP earns, the cap,
 * and what each level adds.
 */
final class LevelsTest extends TestCase
{
    private const BALANCE = __DIR__ . '/../../../config/balance.php';

    public function testTheXpTableRunsFromLevel1ToTheCapWithAFastStart(): void
    {
        $levels = self::levels();

        self::assertSame(10, $levels->maxLevel);
        self::assertSame(0, $levels->mark(1));
        $before = 0;
        $gaps = [];
        for ($level = 2; $level <= 10; $level++) {
            $gaps[$level] = $levels->mark($level) - $before;
            self::assertGreaterThan(0, $gaps[$level], 'Each mark is above the one before.');
            $before = $levels->mark($level);
        }
        self::assertLessThan($gaps[3], $gaps[2], 'A fast start: level 2 comes quickest.');
        for ($level = 4; $level <= 10; $level++) {
            self::assertLessThan($gaps[$level], $gaps[3], 'Then a slower finish: level ' . $level . ' takes more than level 3.');
        }
    }

    public function testTheLevelIsTheHighestMarkReached(): void
    {
        $levels = self::small();

        self::assertSame(1, $levels->level(0));
        self::assertSame(1, $levels->level(99));
        self::assertSame(2, $levels->level(100), 'Exactly on the mark.');
        self::assertSame(2, $levels->level(299));
        self::assertSame(3, $levels->level(300));
        self::assertSame(1, $levels->level(-5), 'Below 0 is level 1.');
    }

    public function testTheCapHoldsAndXpKeepsCountingPastIt(): void
    {
        $levels = self::small();

        self::assertSame(4, $levels->level(600));
        self::assertSame(4, $levels->level(1_000_000), 'Never past the cap.');
        self::assertNull($levels->nextMark(600), 'Nothing after the top level.');
        self::assertNull($levels->nextMark(1_000_000));
        self::assertSame(600, $levels->nextMark(599));

        $real = self::levels();
        self::assertSame(10, $real->level($real->mark(10) + 50_000), 'The real cap is level 10.');
    }

    public function testEachLevelAboveOneAddsTheSameStep(): void
    {
        $levels = self::small();

        self::assertTrue($levels->growth(1)->isNothing());
        self::assertEquals(new Growth(10, 1, 2), $levels->growth(2));
        self::assertEquals(new Growth(30, 3, 6), $levels->growth(4));
        self::assertEquals(new Growth(30, 3, 6), $levels->growth(9), 'No growth past the cap.');

        $real = self::levels();
        $balance = Balance::load(self::BALANCE);
        self::assertEquals(
            new Growth(9 * $balance->int('levels.health'), 9 * $balance->int('levels.attack'), 9 * $balance->int('levels.defense')),
            $real->growth(10),
        );
    }

    public function testAMarkOutsideTheLevelsIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Level must be 1 to 4.');

        self::small()->mark(5);
    }

    public function testEveryBadNumberIsNamed(): void
    {
        try {
            new Levels([1 => 5, 2 => 100, 3 => 100], new Growth(-1, 0, 1001), 3);
            self::fail('Bad numbers must be refused.');
        } catch (SettingsException $exception) {
            $message = $exception->getMessage();
        }

        foreach ([
            "The level numbers in the balance file don't work:",
            'levels.xp.1 must be 0: every player starts at level 1.',
            'levels.xp.3 must be above levels.xp.2.',
            'levels.health is -1. It must be 0 to 1000.',
            'levels.defense is 1001. It must be 0 to 1000.',
        ] as $expected) {
            self::assertStringContainsString($expected, $message);
        }
    }

    public function testTheTableMustMatchTheCap(): void
    {
        $this->expectException(SettingsException::class);
        $this->expectExceptionMessage('levels.xp must give the XP for each level from 1 to 4, in order.');

        new Levels([1 => 0, 2 => 100, 3 => 300], new Growth(), 4);
    }

    /**
     * Four levels: 0, 100, 300 and 600 XP. Each level above 1 adds 10 health, 1 Attack and 2 Defense.
     */
    private static function small(): Levels
    {
        return new Levels([1 => 0, 2 => 100, 3 => 300, 4 => 600], new Growth(10, 1, 2), 4);
    }

    private static function levels(): Levels
    {
        return Levels::fromBalance(Balance::load(self::BALANCE));
    }
}
