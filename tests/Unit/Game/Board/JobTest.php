<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Board;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Board\Tally;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\EnemyStats;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\LogEntry;
use FreeCountry\Game\Combat\LogLine;
use FreeCountry\Game\Combat\Setup;
use PHPUnit\Framework\TestCase;

/**
 * What each job on the board counts, and nothing else (decision 52): a tally of a fight read from
 * its log, a patrol that ended as an event, or a stash move, against each of the twelve jobs in
 * config/story.php.
 */
final class JobTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    public function testAWinCountsForTheWinsJobsThatTakeItAndNothingElse(): void
    {
        // The motor rifleman: a rifleman, Russian.
        self::assertSame(
            ['riflemen' => 1, 'russia-wins' => 1, 'wins' => 1, 'no-bandage' => 1, 'no-fall-back' => 1],
            self::gains(self::fight('motor-rifleman', FightStatus::Won, [LogLine::AttackHit, LogLine::AttackHit, LogLine::Win])),
        );
        // The halcón: a scout, El Corredor's.
        self::assertSame(
            ['scouts' => 1, 'corredor-wins' => 1, 'wins' => 1, 'no-bandage' => 1, 'no-fall-back' => 1],
            self::gains(self::fight('halcon', FightStatus::Won, [LogLine::AttackHit, LogLine::Win])),
        );
        // Each of the other four sides counts for other-wins.
        foreach (['pla-infantryman', 'raider', 'sniper-team', 'spotter'] as $enemy) {
            self::assertSame(1, self::gains(self::fight($enemy, FightStatus::Won, [LogLine::AttackHit, LogLine::Win]))['other-wins'] ?? 0, $enemy);
        }
    }

    public function testALossOrAFallBackCountsForNoWinsJob(): void
    {
        self::assertSame([], self::gains(self::fight('motor-rifleman', FightStatus::Lost, [LogLine::AttackHit, LogLine::Lose])));
        self::assertSame([], self::gains(self::fight('motor-rifleman', FightStatus::FellBack, [LogLine::AttackHit, LogLine::FallBack])));
    }

    public function testABandageOrATryAtFallBackKeepsAWinOffItsJob(): void
    {
        $bandaged = self::gains(self::fight('motor-rifleman', FightStatus::Won, [LogLine::Bandage, LogLine::AttackHit, LogLine::Win]));
        self::assertArrayNotHasKey('no-bandage', $bandaged);
        self::assertSame(1, $bandaged['no-fall-back'] ?? 0);

        // A Bandage with no supplies for it uses nothing, so the win still counts.
        $empty = self::gains(self::fight('motor-rifleman', FightStatus::Won, [LogLine::BandageEmpty, LogLine::AttackHit, LogLine::Win]));
        self::assertSame(1, $empty['no-bandage'] ?? 0);

        // Caught falling back, then won: the player tried it.
        $caught = self::gains(self::fight('motor-rifleman', FightStatus::Won, [LogLine::FallBackCaught, LogLine::AttackHit, LogLine::Win]));
        self::assertArrayNotHasKey('no-fall-back', $caught);
        self::assertSame(1, $caught['no-bandage'] ?? 0);
        self::assertSame(1, $caught['wins'] ?? 0);
    }

    public function testHitsCountWithTheirSetupInAnyFight(): void
    {
        self::assertSame(
            ['aimed-shot' => 2],
            self::gains(self::fight('motor-rifleman', FightStatus::Lost, [LogLine::Aim, LogLine::AimedShotHit, LogLine::Aim, LogLine::AimedShotMiss, LogLine::Aim, LogLine::AimedShotHit, LogLine::Lose])),
            'Two aimed shots hit. A lost fight counts its hits.',
        );
        self::assertSame(
            ['steady-shot' => 1],
            self::gains(self::fight('motor-rifleman', FightStatus::Lost, [LogLine::TakeCover, LogLine::CoverHit, LogLine::AttackHit, LogLine::AttackHit, LogLine::Lose])),
            'An Attack after Take cover is a steady shot. The one after it is not.',
        );
    }

    public function testASetupIsSpentOrLostTheWayTheFightPlaysIt(): void
    {
        // A new setup replaces the old one.
        self::assertSame(['aimed-shot' => 1], self::gains(self::fight('motor-rifleman', FightStatus::Lost, [LogLine::TakeCover, LogLine::Aim, LogLine::AimedShotHit, LogLine::Lose])));
        self::assertSame([], self::gains(self::fight('motor-rifleman', FightStatus::Lost, [LogLine::Aim, LogLine::TakeCover, LogLine::AttackMiss, LogLine::Lose])));
        self::assertSame(['steady-shot' => 1], self::gains(self::fight('motor-rifleman', FightStatus::Lost, [LogLine::Aim, LogLine::TakeCover, LogLine::AttackHit, LogLine::Lose])));
        // A Bandage, a try at Fall back or a miss loses it.
        foreach ([LogLine::Bandage, LogLine::BandageEmpty, LogLine::FallBackCaught, LogLine::AttackMiss] as $between) {
            self::assertSame([], self::gains(self::fight('motor-rifleman', FightStatus::Lost, [LogLine::TakeCover, $between, LogLine::AttackHit, LogLine::Lose])), $between->value);
        }
    }

    public function testAnEventCountsOnlyForTheEventsJob(): void
    {
        self::assertSame(['events' => 1], self::gains(Tally::event()));
    }

    public function testAStashMoveCountsOnlyForTheStashJobAndATakeOutCountsAgainstIt(): void
    {
        self::assertSame(['stash' => 40], self::gains(Tally::stash(40)));
        self::assertSame(['stash' => -15], self::gains(Tally::stash(-15)));
        self::assertSame([], self::gains(Tally::stash(0)));
    }

    /**
     * What a tally adds to each job, by id, leaving out the jobs it adds nothing to.
     *
     * @return array<string, int>
     */
    private static function gains(Tally $tally): array
    {
        $rules = BoardRules::fromBalance(Balance::load(self::ROOT . '/config/balance.php'), Catalog::load(self::ROOT . '/config')->story());
        $gains = [];
        foreach ($rules->jobs() as $id => $job) {
            $gain = $job->gain($tally);
            if ($gain !== 0) {
                $gains[$id] = $gain;
            }
        }

        return $gains;
    }

    /**
     * A tally of a fight that ended with this log, against this enemy.
     *
     * @param list<LogLine> $lines
     */
    private static function fight(string $enemyId, FightStatus $status, array $lines): Tally
    {
        $log = [new LogEntry(LogLine::Contact, 0, 0, 100)];
        foreach ($lines as $round => $line) {
            $log[] = new LogEntry($line, $round + 1, $round + 1, 100);
        }
        $fight = new Fight($enemyId, new EnemyStats(30, 13, 3, 15, 45), 0, count($lines), Setup::None, $status, 1, $log);

        return Tally::fight($fight, Catalog::load(self::ROOT . '/config')->enemy($enemyId));
    }
}
