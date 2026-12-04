<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Content;

use FreeCountry\Content\Lines;
use PHPUnit\Framework\TestCase;

final class LinesTest extends TestCase
{
    public function testFillsInTheNumbers(): void
    {
        self::assertSame('Hit for 7. 40 left.', Lines::fill('Hit for {dmg}. {hp} left.', ['dmg' => 7, 'hp' => 40]));
        self::assertSame('Patched up: +15 for 20 supplies.', Lines::fill('Patched up: +{heal} for {cost} supplies.', ['heal' => 15, 'cost' => 20]));
    }

    public function testCapitalizesTheEnemyWhereASentenceStarts(): void
    {
        $values = ['enemy' => 'the halcón'];

        self::assertSame('The halcón hits you.', Lines::fill('{enemy} hits you.', $values));
        self::assertSame('You hit the halcón. The halcón staggers!', Lines::fill('You hit {enemy}. {enemy} staggers!', $values));
        self::assertSame('Down! The halcón runs.', Lines::fill('Down! {enemy} runs.', $values));
        self::assertSame('"The halcón is down," you say.', Lines::fill('"{enemy} is down," you say.', $values));
        self::assertSame('Shots from the halcón go wide.', Lines::fill('Shots from {enemy} go wide.', $values), 'Not mid-sentence.');
        self::assertSame('Él ve al halcón.', Lines::fill('Él ve al {enemy}.', ['enemy' => 'halcón']));
    }

    public function testANameThatIsAlwaysCapitalizedStaysThatWay(): void
    {
        $values = ['enemy' => 'the VDV paratrooper'];

        self::assertSame('The VDV paratrooper lands.', Lines::fill('{enemy} lands.', $values));
        self::assertSame('You hit the VDV paratrooper.', Lines::fill('You hit {enemy}.', $values));
    }

    public function testLeavesAPlaceholderWithoutAValueAlone(): void
    {
        self::assertSame('{xp} XP. No placeholders here.', Lines::fill('{xp} XP. No placeholders here.', []));
    }

    public function testPicksTheSameLineForTheSameSeedAndSalt(): void
    {
        $lines = ['one', 'two', 'three'];

        self::assertSame(Lines::pick($lines, 42, 'log-1'), Lines::pick($lines, 42, 'log-1'));
        self::assertSame('only', Lines::pick(['only'], 42, 'log-1'));

        $picked = [];
        for ($i = 0; $i < 300; $i++) {
            $picked[Lines::pick($lines, 42, 'log-' . $i)] = true;
        }
        self::assertCount(3, $picked, 'Every line gets its turn across a fight.');
    }
}
