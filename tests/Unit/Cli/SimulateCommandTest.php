<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Cli;

use FreeCountry\Cli\SimulateCommand;
use PHPUnit\Framework\TestCase;

final class SimulateCommandTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testPrintsBothTablesAndTheTargets(): void
    {
        [$code, $out, $err] = $this->simulate(['--fights=300', '--days=1500']);

        foreach ([
            '# Simulator results',
            'Seed 1, with the numbers in config/balance.php.',
            '## Fights',
            '| Enemy | Role | Win rate | Rounds | Health lost | XP a win: Q, P, H | Supplies a win: Q, P, H |',
            '| recon-scout | Scout | ',
            '| 5, 10, 20 | 15, 30, 60 |',
            '| Risk | Win rate | Rounds | Health lost | XP a win | Supplies a win |',
            '## Days',
            '1,500 days per player, one after another.',
            'Then they carry 40 supplies, enough for 2 Bandages, and stash the rest,',
            '### One sitting',
            'All 15 patrols in one sitting, with no natural healing: the worst case. The targets use it.',
            '### Two sittings',
            'Patrols 1 to 8, then 9 to 15, 240 minutes later. In between, natural healing brings back up to 100 health.',
            '| Player | Picks | Days lost | Patrols | Wins | XP | Aid station heals | Bandages |',
            '| Quiet player | Quiet every time | ',
            '| Patrol player | Patrol every time | ',
            '| Hunter | Hunt, with a Patrol every 5th | ',
            "| Player | Earned | Aid station | Bandages | Lost | Carried at day's end | Stash growth |",
            '## Targets',
            '| Days lost, Quiet player | About 1 in 10 (7.0% to 13.0%) | ',
            '| Days lost, Patrol player | About 1 in 5 (15.0% to 25.0%) | ',
            '| A full heal, in Patrol wins | About 2 (1.6 to 2.4) | ',
        ] as $expected) {
            self::assertStringContainsString($expected, $out);
        }
        self::assertSame(2, substr_count($out, '| Quiet player | Quiet every time | '), 'One row in each sitting pattern.');
        self::assertSame(3, substr_count(self::section($out, '## Targets'), '| Days lost, '), 'The targets use one sitting only.');
        self::assertSame(str_contains($out, '| No |') ? 1 : 0, $code, $err);
    }

    public function testTheSameSeedPrintsTheSameResults(): void
    {
        [, $first] = $this->simulate(['days', '--days=200', '--seed=9']);
        [, $again] = $this->simulate(['days', '--days=200', '--seed=9']);
        [, $both] = $this->simulate(['--fights=10', '--days=200', '--seed=9']);

        self::assertSame($first, $again);
        self::assertStringNotContainsString('## Fights', $first);
        self::assertStringContainsString(self::section($first, '## Days'), $both, 'Each simulator rolls its own dice from the seed.');
    }

    public function testFightsAlone(): void
    {
        [, $out] = $this->simulate(['fights', '--fights=20']);

        self::assertStringContainsString('## Fights', $out);
        self::assertStringNotContainsString('## Days', $out);
        self::assertStringContainsString('| Rounds a fight, Hunt | 3 to 5 | ', $out);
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
            [['fights', 'days'], 'Give at most one of fights and days.'],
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
