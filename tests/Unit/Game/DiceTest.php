<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game;

use FreeCountry\Game\RandomDice;
use FreeCountry\Tests\Support\ScriptedDice;
use PHPUnit\Framework\TestCase;

final class DiceTest extends TestCase
{
    public function testTheSameSeedRollsTheSameNumbers(): void
    {
        $rolls = static function (int $seed): array {
            $dice = RandomDice::seeded($seed);

            return array_map(static fn (): int => $dice->roll(1, 1000), range(1, 20));
        };

        self::assertSame($rolls(7), $rolls(7));
        self::assertNotSame($rolls(7), $rolls(8));
    }

    public function testRollsStayInRange(): void
    {
        $dice = new RandomDice();
        for ($i = 0; $i < 500; $i++) {
            $roll = $dice->roll(3, 6);
            self::assertGreaterThanOrEqual(3, $roll);
            self::assertLessThanOrEqual(6, $roll);
        }
    }

    public function testPercentRollsOneToAHundred(): void
    {
        $dice = new ScriptedDice(25, 26, 1, 100);

        self::assertTrue($dice->percent(25), 'A roll of 25 is within 25 percent.');
        self::assertFalse($dice->percent(25));
        self::assertFalse($dice->percent(0), 'Zero percent never happens.');
        self::assertTrue($dice->percent(100), 'A hundred percent always happens.');
        self::assertSame([[1, 100], [1, 100], [1, 100], [1, 100]], $dice->asked);
    }

    public function testPickWalksTheWeights(): void
    {
        $weights = ['scout' => 22, 'rifleman' => 36, 'specialist' => 0, 'heavy' => 42];
        $dice = new ScriptedDice(1, 22, 23, 58, 59, 100);

        self::assertSame(['scout', 'scout', 'rifleman', 'rifleman', 'heavy', 'heavy'], array_map(static fn (): string => $dice->pick($weights), range(1, 6)));
        self::assertSame([1, 100], $dice->asked[0], 'One roll over the total weight.');
    }

    public function testPickRefusesWeightsThatCanNeverPick(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ScriptedDice())->pick(['scout' => 0, 'heavy' => 0]);
    }

    public function testPickRefusesANegativeWeight(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new ScriptedDice())->pick(['scout' => 5, 'heavy' => -1]);
    }

    public function testOnePicksByPlace(): void
    {
        $dice = new ScriptedDice(0, 2);

        self::assertSame('a', $dice->one(['a', 'b', 'c']));
        self::assertSame('c', $dice->one(['a', 'b', 'c']));
        self::assertSame([[0, 2], [0, 2]], $dice->asked);
    }

    public function testAScriptOutOfStepFailsLoudly(): void
    {
        $dice = new ScriptedDice(7);

        try {
            $dice->roll(1, 6);
            self::fail('A roll outside the range must fail.');
        } catch (\LogicException $exception) {
            self::assertSame('The script rolled 7 for a roll of 1 to 6.', $exception->getMessage());
        }

        $this->expectExceptionMessage('The script ran out');
        $dice->roll(1, 6);
    }
}
