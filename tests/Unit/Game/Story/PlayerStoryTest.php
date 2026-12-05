<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Story;

use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\LogEntry;
use FreeCountry\Game\Combat\LogLine;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Story\PlayerStory;
use PHPUnit\Framework\TestCase;

/**
 * A player's place on the story path: every change is a new story action, so the serial every
 * story form carries moves on with it.
 */
final class PlayerStoryTest extends TestCase
{
    public function testANewPlayerHasNotStartedInvasionNight(): void
    {
        $story = PlayerStory::fresh(7);

        self::assertSame([7, 0, 0, false, 0, false, false, []], [
            $story->playerId,
            $story->serial,
            $story->nightStep,
            $story->nightDone,
            $story->briefingsHad,
            $story->bakalarBeaten,
            $story->next,
            $story->found,
        ]);
        self::assertNull($story->nightFight);
    }

    public function testEveryChangeMovesTheSerialOnAndKeepsTheRest(): void
    {
        $fight = new Fight('recon-scout', new EnemyStats(24, 8, 2, 10, 30), 24, 0, Setup::None, FightStatus::Open, 1, [new LogEntry(LogLine::Contact, 0, 0, 100)]);
        $story = PlayerStory::fresh(7)->with(nightStep: 3, nightFight: $fight);

        self::assertSame(1, $story->serial);
        self::assertSame(3, $story->nightStep);
        self::assertSame($fight, $story->nightFight);

        $story = $story->with(found: ['story-2']);
        self::assertSame(2, $story->serial);
        self::assertSame($fight, $story->nightFight, 'A fight stays unless it is cleared.');
        self::assertTrue($story->hasFound('story-2'));
        self::assertFalse($story->hasFound('story-1'));

        $story = $story->with(nightFight: false, nightDone: true, briefingsHad: 1);
        self::assertSame(3, $story->serial);
        self::assertNull($story->nightFight);
        self::assertTrue($story->nightDone);
        self::assertSame(1, $story->briefingsHad);
        self::assertSame(['story-2'], $story->found);
    }
}
