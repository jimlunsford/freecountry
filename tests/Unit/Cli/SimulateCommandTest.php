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
            '| Level | XP | Health | Attack | Defense | Tier | Kit | Scout | Rifleman | Specialist | Heavy |',
            '| 1 | 0 | 100 | 12 | 6 | 1 | Scope 1 | 24, 9, 2 | 30, 13, 3 | 32, 16, 4 | 36, 21, 5 |',
            '| 3 | 400 | 120 | 15 | 10 | 2 | Plate carrier insert 1 | ',
            '| 10 | 4,800 | 190 | 25 | 19 | 5 | Scope 3 | ',
            "Enemy growth: against a player of each level, every enemy's health and Attack as a percent of its level 1 numbers.",
            "| Level | Health | Attack |\n| ---: | ---: | ---: |\n| 1 | 100% | 100% |",
            '| 10 | 220% | 300% |',
            "| Tier | Level | Dutch's weapon | Dutch's armor | Price: weapon, armor | Drop weapon | Drop armor | Captured: weapon, armor | Dutch pays: weapon, armor |",
            '| 1 | 1 | +7 Attack | +3 Defense | 100, 100 | +8 Attack | +4 Defense | 400, 400 | 30, 30 |',
            '| 5 | 9 | +11 Attack | +7 Defense | 850, 850 | +12 Attack | +8 Defense | 3,400, 3,400 | 255, 255 |',
            'The captured piece is a drop on Dutch\'s shelf, at 4 times his price for its slot.',
            'The mechanic pays 10% less and gets 10% more.',
            'The pack holds 10 items.',
            '| Kit | Grade | Level | Adds | Price | Dutch pays |',
            '| Scope | 2 | 5 | Scope 2: aimed shot +75% damage | 350 | 105 |',
            '| Plate carrier insert | 1 | 3 | Plate carrier insert 1: +1 Defense | 200 | 60 |',
            '## Fights',
            '| Enemy | Role | Win rate | Rounds | Health lost | XP a win: Q, P, H | Supplies a win: Q, P, H |',
            '| recon-scout | Scout | ',
            '| 6, 10, 20 | 23, 30, 60 |',
            '| Level | Win rate: Q, P, H | Rounds: Q, P, H | Health lost: Q, P, H | Supplies a win: Q, P, H |',
            '## Days',
            '150 days per player at level 1, one after another.',
            '### One sitting',
            'Take cover by their fight plan: the move that leaves them the most health on average, with a loss counted as 100% of full',
            'All 15 patrols in one sitting, with no natural healing: the worst case. The targets use it.',
            '### Two sittings',
            'Patrols 1 to 8, then 9 to 15, 240 minutes later. In between, natural healing brings back up to 100 health.',
            '| Player | Picks | Days lost | Patrols | Wins | XP | Aid station heals | Bandages |',
            '| Quiet player | Quiet every time | ',
            '| Patrol player | Patrol every time | ',
            '| Hunter | Hunt, with a Patrol every 5th | ',
            "| Player | Earned | Aid station | Bandages | Lost | Carried at day's end | Stash growth |",
            '## Every level',
            '| Level | Tier | Kit | Days lost: Q, P, H | XP a day: Q, P, H | Supplies kept a day: Q, P, H | Rounds: Q, P, H |',
            '| 7 | 4 | Plate carrier insert 2 | ',
            'Take cover (decision 46): the same players, and the same players if they never took cover.',
            '| Level | Days lost without cover: Q, P, H | Saved: Q, P, H | Fights: Q, P, H | Under half: Q, P, H | Half or more: Q, P, H | Health: Q, P, H |',
            '| Level | Health | Attack | Defense | Days lost: Q, P, H | XP a day: Q, P, H |',
            '| 5 | 140 | 9 | 7 | ',
            '## Boss runs',
            '| Run | Level | Guard share | Guards | Boss | Win: XP, supplies | Signature move | Boss gear |',
            '| bakalar | 8 | 86% | dog-team 52, 33, 4; vdv-paratrooper 59, 43, 5 | bakalar-boss 62, 54, 5 | 200, 560 | warned-strike | bakalar-weapon: +12 Attack, level 8 |',
            '| city-hall | 10 | 86% | enforcer 60, 41, 4; vdv-paratrooper 68, 54, 5 | city-hall-boss 130, 26, 7 | 200, 555 | extra-guard | city-hall-armor: +9 Defense, level 10 |',
            'warned-strike: on 45% of the boss\'s turns it warns, in place of its attack,',
            'extra-guard: the first time the boss is under 50% of its full health on its turn, it calls a guard, once a fight.',
            '100 runs of each boss run per player, each from full health,',
            '| Run | Player | Level | Won | Lost to: guard 1, guard 2, boss | Health left | Bandages | Rounds |',
            '| bakalar | Careful, firefighter | 8 | ',
            '| bakalar | Ignores the warnings | 8 | ',
            '| bakalar | Careful, a level under | 7 | ',
            '| city-hall | Bandages earlier while the guard fires | 10 | ',
            '| city-hall | Careful, a level under | 9 | ',
            '### Freed Columbus',
            '150 days per player at level 10, in one sitting,',
            'every patrol fight is a holdout: the same enemies at 67% of their health and Attack, paying 88% of what',
            '| Player | Days lost: before, freed | XP a day: before, freed | Change | Supplies a day: before, freed | Change |',
            '| Hunter | ',
            '## Careers',
            '| Player | XP a day | Days lost | Level 2 | Level 3 | Level 4 | Level 5 | Level 6 | Level 7 | Level 8 | Level 9 | Level 10 |',
            'These careers find',
            '| Player | Tier | Level reached | Weapon worn | Armor worn | After: weapon, armor |',
            '| Patrol player | 2 (level 3) | ',
            '| Player | Level 1: Scope 1 | Level 3: Plate carrier insert 1 | Level 5: Scope 2 | Level 7: Plate carrier insert 2 | Level 9: Scope 3 |',
            "| Player | Kept a day | Kept | Spent at Dutch's | Dutch paid | Items bought | Spent |",
            '| Patrol player, mechanic | ',
            '| Tier | Weapon | Armor | Days of savings: Q, P, H |',
            '| 5 | 3,400 | 3,400 | ',
            'one win in 500 on Quiet, 55 on Patrol and 7 on Hunt drops',
            "| Player | Days lost | Level 10 | Drops worn | Drops sold | Items bought | Spent at Dutch's | Dutch paid | After, tier 2 | After, tier 3 | After, tier 4 | After, tier 5 |",
            '| Player | Tier 1 | Tier 2 | Tier 3 | Tier 4 | Tier 5 | In all | A day | Days between |',
            'The story path, in the careers above (decisions 47, 54 and 59).',
            "a patrol's event is a story event from it 75% of the time. Once the player has the level the next step waits",
            'on, every patrol is a story event until the set is found.',
            "Harlan's briefings at levels 2 (25 supplies), 4 (50 supplies), 6 (75 supplies), 8 (100 supplies),",
            "Harlan's drops come to 250 supplies",
            '| Player | Step | Set | Level | Waits | Wait: average, most |',
            '| Quiet player | Briefing 1, level 2 | ',
            '| Hunter | City Hall, level 10 | ',
            'The boss runs, in the same careers. Bakalar opens with the level 8 briefing, and City Hall at level 10 once Bakalar is beaten and',
            '| Player | Run | Tried: average, slow | Opening to win: average, slow | Won |',
            '| Quiet player | bakalar | ',
            '| Hunter | city-hall | ',
            'The board counts the days with no boss run: a lost run ends the day before its first',
            'The safehouse board, in the careers above (decisions 52 and 53). Each game day puts up 3 of the 12 jobs',
            '| Job | Count | Pays | Done, Quiet player | Done, Patrol player | Done, Hunter |',
            '| riflemen | 1 | 10 | ',
            '| stash | 100 | 10 | ',
            'The whole board, and the second wind. Every 10 full boards give one, and a player holds 2 at most.',
            '| Player | Full board | Second wind every | Pay a day | Of earned | Lost days a week | Second winds a week | Saved |',
            '| Hunter | ',
            '## Gear',
            '### Level 1',
            '| Gear | Days lost: Q, P, H | Change: Q, P, H | XP a day: Q, P, H |',
            "| Dutch's tier 1, Scope 1 | ",
            '| Drop weapon, +1 Attack | ',
            '| Drop armor, +1 Defense | ',
            '| Drop weapon and armor | ',
            '| No kit | ',
            '| Trauma kit 1: Bandage +1% of full health | ',
            '| Radio 1: +5% events | ',
            '### Level 5',
            "| Dutch's tier 3, Scope 2 | ",
            '| Scope 1: aimed shot +50% damage | ',
            '| Plate carrier insert 1: +1 Defense | ',
            '### Level 10',
            "| Dutch's tier 5, Scope 3 | ",
            '| Plate carrier insert 2: +2 Defense | ',
            '## Backgrounds',
            '| Background | Days lost: Q, P, H | XP a day: Q, P, H | Supplies kept a day: Q, P, H | Moved first: Q, P, H |',
            '| Firefighter | ',
            '## Targets',
            '| Rounds a fight, Patrol, every level | 3 to 5 | ',
            '| Supplies against Patrol | Hunt double, Quiet set by the price pace | Quiet 76%, Hunt 200% | Yes |',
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
            "| Dutch's weapon and armor, Quiet player | Around the level's day (at most 2 days after) | ",
            '| Best kit, Hunter | Within a few days of its level (at most 3) | ',
            "| Spent at Dutch's, Patrol player | At least 50.0% of what they keep and sell | ",
            '| The captured piece, in days of Patrol savings | A real saving goal (at least 3 days at every tier from 2) | ',
            '| Backgrounds, days lost, Hunter | Fewest to most, at most 7.0 points | ',
            '| Story sets in time, Quiet player | Each set from the second found before its level, nearly every career (at least 95.0%) | ',
            '| Story sets in time, Patrol player | Each set from the second found before its level, nearly every career (at least 95.0%) | ',
            '| Board jobs, Quiet player | Each job done on at least 85.0% of the days it is up | ',
            '| Board jobs, Hunter | Each job done on at least 85.0% of the days it is up, but riflemen, scouts, events | ',
            '| Board jobs out of reach, Hunter | Each job done on at least 85.0% of the days it is up, at any count | riflemen ',
            '| Full board, Patrol player | About 70.0% of days or more, so a second wind every 14.3 days or sooner | ',
            '| Board pay, Hunter | Small: at most 10.0% of what a day earns besides | ',
            '| Boss numbers, bakalar-boss Attack | Higher than either guard\'s, grown to level 8 | 54, against 38 and 50 | Yes |',
            '| Boss numbers, city-hall-boss health | More than any other enemy, bakalar-boss and every enemy at level 10 included | 130, against 79 at most at level 10 and 62 for bakalar-boss | Yes |',
            '| Boss numbers, city-hall-boss Attack | Lower than either guard\'s, grown to level 10, at the run\'s guard share of 86% | 26, against 41 and 54 | Yes |',
            '| Boss numbers, each its own | No two bosses share a number: health, Attack and Defense each differ | Health 62 and 130, Attack 54 and 26, Defense 5 and 7 | Yes |',
            '| Boss run won, bakalar | 40.0% to 60.0%, with no background and with each | ',
            '| Boss run won, city-hall | 40.0% to 60.0%, with no background and with each | ',
            '| Ignores the warnings, bakalar | Clearly fewer wins than the careful player (at most 50.0% as many) | ',
            '| Holdouts, days lost, Quiet player | Clearly fewer than before City Hall (at most 50.0% as many) | ',
            '| Holdouts, XP and supplies a day, Hunter | Within 10.0% of a day before City Hall | ',
            '| Days trying, bakalar, Quiet player | About 2 on average (1.5 to 2.5) | ',
            '| Days trying, city-hall, Hunter | About 2 on average (1.5 to 2.5) | ',
            '| Columbus freed, Patrol player | About a month (day 24 to 36) | ',
            '| Columbus freed, Quiet player | About 2 months (day 45 to 75) | ',
            '| Columbus freed, Hunter, against Patrol | About half the time (40.0% to 60.0%) | ',
        ] as $expected) {
            self::assertStringContainsString($expected, $out);
        }
        self::assertSame(2, substr_count($out, '| Quiet player | Quiet every time | '), 'One row in each sitting pattern.');
        self::assertStringNotContainsString('| Board jobs out of reach, Quiet player', $out, 'Every Quiet job is in reach (decision 60).');
        self::assertStringNotContainsString('| Board jobs out of reach, Patrol player', $out, 'Every Patrol job is in reach.');
        self::assertSame(6, substr_count(self::section($out, '## Targets'), '| Days lost, '), 'At level 1 and at every level, in one sitting.');
        self::assertSame(3, substr_count(self::section($out, '## Targets'), '| No level harder than level 1, '), 'One for each player.');
        self::assertSame(1, substr_count(self::section($out, '## Targets'), '| Board jobs out of reach, '), 'Only the Hunter, since decision 60.');
        self::assertSame(3, substr_count(self::section($out, '## Targets'), '| Full board, '), 'One for each player.');
        self::assertSame(6, substr_count(self::section($out, '## Targets'), '| Holdouts, '), 'Two for each player.');
        self::assertSame(6, substr_count(self::section($out, '## Targets'), '| Days trying, '), 'Each boss, for each player.');
        self::assertSame(4, substr_count(self::section($out, '## Targets'), '| Boss numbers, '), 'Decision 66: three rules on the numbers, one in two parts.');
        self::assertSame(1, substr_count(self::section($out, '## Targets'), '| Ignores the warnings, '), 'Only the boss that warns.');
        self::assertSame(2, substr_count(self::section($out, '## Boss runs'), '| Careful, mechanic | '), 'Each run, with each background.');
        self::assertStringContainsString("Out of reach: no number the game's content allows gets there.", $out, 'Scouts on Hunt, at least.');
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
            'runs' => ['## Boss runs', '| Holdouts, XP and supplies a day, Patrol player | '],
            'careers' => ['## Careers', '| Hunter, level 10, against Patrol | '],
            'backgrounds' => ['## Backgrounds', '| Backgrounds, XP a day, Quiet player | '],
            'gear' => ['## Gear', '| Drop weapon and armor | '],
        ] as $section => [$heading, $target]) {
            [, $out] = $this->simulate([$section, '--fights=20', '--days=20', '--careers=2']);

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
            [['fights', 'days'], 'Give at most one of fights, days, levels, runs, careers, backgrounds, gear.'],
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
