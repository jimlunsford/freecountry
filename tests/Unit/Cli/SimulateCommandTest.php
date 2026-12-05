<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Cli;

use FreeCountry\Cli\SimulateCommand;
use PHPUnit\Framework\TestCase;

final class SimulateCommandTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testPrintsEveryTableAndTheTargets(): void
    {
        [$code, $out, $err] = $this->simulate(['--fights=100', '--days=150', '--careers=4']);

        foreach ([
            '# Simulator results',
            'Seed 1, with the numbers in config/balance.php.',
            '## Levels',
            '| Level | XP | Health | Attack | Defense | Tier | Scout | Rifleman | Specialist | Heavy |',
            '| 1 | 0 | 100 | 12 | 6 | 1 | 24, 8, 2 | 30, 13, 3 | 32, 15, 4 | 36, 20, 5 |',
            '| 10 | 4,800 | 190 | 25 | 19 | 5 | ',
            "Enemy growth: against a player of each level, every enemy's health and Attack as a percent of its level 1 numbers.",
            "| Level | Health | Attack |\n| ---: | ---: | ---: |\n| 1 | 100% | 100% |",
            '| 10 | 220% | 285% |',
            "| Tier | Level | Dutch's weapon | Dutch's armor | Drop weapon | Drop armor |",
            '| 1 | 1 | +7 Attack | +3 Defense | +8 Attack | +4 Defense |',
            '| 5 | 9 | +11 Attack | +7 Defense | +12 Attack | +8 Defense |',
            'The pack holds 10 items.',
            '| Kit | Grade | Level | Adds |',
            '| Scope | 2 | 5 | Scope 2: aimed shot +75% damage |',
            '| Plate carrier insert | 1 | 3 | Plate carrier insert 1: Take cover +5 Defense |',
            '## Fights',
            '| Enemy | Role | Win rate | Rounds | Health lost | XP a win: Q, P, H | Supplies a win: Q, P, H |',
            '| recon-scout | Scout | ',
            '| 6, 10, 20 | 15, 30, 60 |',
            '| Level | Win rate: Q, P, H | Rounds: Q, P, H | Health lost: Q, P, H | Supplies a win: Q, P, H |',
            '## Days',
            '150 days per player at level 1, one after another.',
            '### One sitting',
            'All 15 patrols in one sitting, with no natural healing: the worst case. The targets use it.',
            '### Two sittings',
            'Patrols 1 to 8, then 9 to 15, 240 minutes later. In between, natural healing brings back up to 100 health.',
            '| Player | Picks | Days lost | Patrols | Wins | XP | Aid station heals | Bandages |',
            '| Quiet player | Quiet every time | ',
            '| Patrol player | Patrol every time | ',
            '| Hunter | Hunt, with a Patrol every 5th | ',
            "| Player | Earned | Aid station | Bandages | Lost | Carried at day's end | Stash growth |",
            '## Every level',
            '| Level | Tier | Days lost: Q, P, H | XP a day: Q, P, H | Supplies kept a day: Q, P, H | Rounds: Q, P, H |',
            '| Level | Health | Attack | Defense | Days lost: Q, P, H | XP a day: Q, P, H |',
            '| 5 | 140 | 9 | 7 | ',
            '## Careers',
            '| Player | XP a day | Days lost | Level 2 | Level 3 | Level 4 | Level 5 | Level 6 | Level 7 | Level 8 | Level 9 | Level 10 |',
            "one in 500 on\nQuiet, 55 on Patrol and 7 on Hunt.",
            '| Player | Tier 1 | Tier 2 | Tier 3 | Tier 4 | Tier 5 | In all | A day | Days between |',
            '## Gear',
            '### Level 1',
            '| Gear | Days lost: Q, P, H | Change: Q, P, H | XP a day: Q, P, H |',
            "| Dutch's tier 1, no kit | ",
            '| Drop weapon, +1 Attack | ',
            '| Drop armor, +1 Defense | ',
            '| Drop weapon and armor | ',
            '| Scope 1: aimed shot +50% damage | ',
            '| Trauma kit 1: Bandage +1% of full health | ',
            '| Radio 1: +5% events | ',
            '### Level 5',
            '| Plate carrier insert 1: Take cover +5 Defense | ',
            '### Level 10',
            "| Dutch's tier 5, no kit | ",
            '| Scope 3: aimed shot +90% damage | ',
            '## Backgrounds',
            '| Background | Days lost: Q, P, H | XP a day: Q, P, H | Supplies kept a day: Q, P, H | Moved first: Q, P, H |',
            '| Firefighter | ',
            '## Targets',
            '| Rounds a fight, Patrol, every level | 3 to 5 | ',
            '| Supplies against Patrol | Quiet half, Hunt double | Quiet 51%, Hunt 200% | Yes |',
            '| A full heal, in Patrol wins, level 10 | About 2 (1.6 to 2.4) | ',
            '| Days lost, Quiet player | About 1 in 10 (7.0% to 13.0%) | ',
            '| Days lost, Patrol player | About 1 in 5 (15.0% to 25.0%) | ',
            '| Days lost, Patrol player, every level | 13.0% to 25.0%, and 15.0% to 25.0% at level 1 | ',
            '| No level harder than level 1, Patrol player | At most ',
            '| Patrol player, level 10 | Around day 25 (22 to 28) | ',
            '| Quiet player, XP a day against Patrol | About half (45.0% to 55.0%) | ',
            '| Drops a tier, Patrol player | About 1 (0.7 to 1.4) | ',
            '| Drops a day, Patrol player | One every 5 days or so (0.15 to 0.25) | ',
            '| Drops a tier, Hunter | About 3 (2.2 to 4.0) | ',
            '| Drops a tier, Quiet player | Almost none (at most 0.5) | ',
            '| Backgrounds, days lost, Hunter | Fewest to most, at most 7.0 points | ',
        ] as $expected) {
            self::assertStringContainsString($expected, $out);
        }
        self::assertSame(2, substr_count($out, '| Quiet player | Quiet every time | '), 'One row in each sitting pattern.');
        self::assertSame(6, substr_count(self::section($out, '## Targets'), '| Days lost, '), 'At level 1 and at every level, in one sitting.');
        self::assertSame(3, substr_count(self::section($out, '## Targets'), '| No level harder than level 1, '), 'One for each player.');
        $levelOne = explode('### Level 5', self::section($out, '## Gear'))[0];
        self::assertStringNotContainsString('| Plate carrier insert', $levelOne, 'No row for a grade above the level: the insert needs level 3.');
        self::assertStringNotContainsString('| Scope 2', $levelOne);
        self::assertSame(str_contains($out, '| No |') ? 1 : 0, $code, $err);
    }

    public function testTheSameSeedPrintsTheSameResults(): void
    {
        [, $first] = $this->simulate(['days', '--days=200', '--seed=9']);
        [, $again] = $this->simulate(['days', '--days=200', '--seed=9']);
        [, $all] = $this->simulate(['--fights=10', '--days=200', '--careers=2', '--seed=9']);

        self::assertSame($first, $again);
        self::assertStringNotContainsString('## Fights', $first);
        self::assertStringContainsString(self::section($first, '## Days'), $all, 'Each simulator rolls its own dice from the seed.');
    }

    public function testFightsAlone(): void
    {
        [, $out] = $this->simulate(['fights', '--fights=20']);

        self::assertStringContainsString('## Levels', $out);
        self::assertStringContainsString('## Fights', $out);
        self::assertStringNotContainsString('## Days', $out);
        self::assertStringContainsString('| Rounds a fight, Hunt, every level | 3 to 5 | ', $out);
    }

    public function testEachOtherSectionAlone(): void
    {
        foreach ([
            'levels' => ['## Every level', '| Days lost, Hunter, every level | '],
            'careers' => ['## Careers', '| Hunter, level 10, against Patrol | '],
            'backgrounds' => ['## Backgrounds', '| Backgrounds, XP a day, Quiet player | '],
            'gear' => ['## Gear', '| Drop weapon and armor | '],
        ] as $section => [$heading, $target]) {
            [, $out] = $this->simulate([$section, '--days=20', '--careers=2']);

            self::assertStringContainsString($heading, $out, $section);
            self::assertStringContainsString($target, $out, $section);
            self::assertStringNotContainsString('## Fights', $out, $section);
            self::assertStringNotContainsString('## Days', $out, $section);
        }
    }

    public function testShowsHelp(): void
    {
        [$code, $out] = $this->simulate(['--help']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Usage: bin/simulate', $out);
    }

    public function testRefusesBadOptions(): void
    {
        foreach ([
            [['--days=0'], '--days must be 1 to 1000000.'],
            [['--seed=abc'], 'Unknown option: --seed=abc'],
            [['fights', 'days'], 'Give at most one of fights, days, levels, careers, backgrounds, gear.'],
            [['--careers=0'], '--careers must be 1 to 1000000.'],
            [['--fast'], 'Unknown option: --fast'],
        ] as [$args, $message]) {
            [$code, , $err] = $this->simulate($args);
            self::assertSame(2, $code, $message);
            self::assertStringContainsString($message, $err);
        }
    }

    /**
     * @param list<string> $args
     * @return array{int, string, string}
     */
    private function simulate(array $args): array
    {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        self::assertIsResource($out);
        self::assertIsResource($err);

        $code = (new SimulateCommand((string) realpath(self::ROOT), $out, $err))->run($args);

        rewind($out);
        rewind($err);

        return [$code, (string) stream_get_contents($out), (string) stream_get_contents($err)];
    }

    /**
     * A section of the output, from its heading to the next.
     */
    private static function section(string $out, string $heading): string
    {
        $start = strpos($out, $heading);
        self::assertNotFalse($start);
        $end = strpos($out, "\n## ", $start + 1);

        return substr($out, $start, $end === false ? null : $end - $start);
    }
}
