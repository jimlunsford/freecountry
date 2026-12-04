<?php

declare(strict_types=1);

namespace FreeCountry\Cli;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\HealingRules;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\RandomDice;
use FreeCountry\Game\Simulation\DayResults;
use FreeCountry\Game\Simulation\DaySimulator;
use FreeCountry\Game\Simulation\EnemyFights;
use FreeCountry\Game\Simulation\FightSimulator;
use FreeCountry\Game\Simulation\PlayStyle;
use FreeCountry\Game\Simulation\RiskFights;
use FreeCountry\Game\Simulation\TargetCheck;
use FreeCountry\Game\Simulation\Targets;

/**
 * bin/simulate: run the fight and day simulators with the numbers in config/balance.php, and
 * print the results as Markdown tables, then the targets. The same seed gives the same results.
 *
 * It exits 1 when a target misses, so a script can tell.
 */
final class SimulateCommand
{
    public const DEFAULT_SEED = 1;
    public const DEFAULT_FIGHTS = 5000;
    public const DEFAULT_DAYS = 10000;

    /** The largest count of fights per enemy or days per player. */
    private const MAX_COUNT = 1000000;

    private const MAX_SEED = 2147483647;

    private const USAGE = <<<'TEXT'
        Usage: bin/simulate [fights|days] [--seed=N] [--fights=N] [--days=N]

        Runs the fight simulator, the day simulator, or both (the default), with the numbers in
        config/balance.php. Prints the results as Markdown tables, then the targets.

          fights      Only the fight simulator: each enemy, from full health.
          days        Only the day simulator: a careful player's whole day.
          --seed=N    The seed for every die. The same seed gives the same results. Default 1.
          --fights=N  Fights per enemy. Default 5000.
          --days=N    Days per player. Default 10000.

        Exits 1 when a target misses.

        TEXT;

    /**
     * @param resource $out
     * @param resource $err
     */
    public function __construct(
        private readonly string $projectRoot,
        private readonly mixed $out,
        private readonly mixed $err,
    ) {
    }

    /**
     * @param list<string> $args
     */
    public function run(array $args): int
    {
        if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
            $this->write($this->out, self::USAGE);

            return 0;
        }

        $options = $this->options($args);
        if (is_string($options)) {
            $this->write($this->err, $options . "\n\n" . self::USAGE);

            return 2;
        }

        $balance = Balance::load($this->projectRoot . '/config/balance.php');
        $catalog = Catalog::load($this->projectRoot . '/config');

        $this->write($this->out, sprintf("# Simulator results\n\nSeed %d, with the numbers in config/balance.php.\n", $options['seed']));

        $checks = [];
        if ($options['fights'] !== null) {
            $checks = [...$checks, ...$this->fights($balance, $catalog, $options['seed'], $options['fights'])];
        }
        if ($options['days'] !== null) {
            $checks = [...$checks, ...$this->days($balance, $catalog, $options['seed'], $options['days'])];
        }

        $this->write($this->out, "\n## Targets\n\n" . self::table(
            ['Target', 'Goal', 'Result', 'Holds'],
            array_map(static fn (TargetCheck $check): array => [$check->target, $check->goal, $check->result, $check->holds ? 'Yes' : 'No'], $checks),
            ['left', 'left', 'right', 'left'],
        ));

        $missed = array_filter($checks, static fn (TargetCheck $check): bool => !$check->holds);
        if ($missed !== []) {
            $this->write($this->err, sprintf("%d %s missed.\n", count($missed), count($missed) === 1 ? 'target' : 'targets'));

            return 1;
        }

        return 0;
    }

    /**
     * Each simulator rolls its own dice from the seed, so a run of one alone gives the same
     * results as a run of both.
     *
     * @return list<TargetCheck>
     */
    private function fights(Balance $balance, Catalog $catalog, int $seed, int $fights): array
    {
        $simulator = FightSimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed));
        $rules = $simulator->patrolRules();
        $enemies = $simulator->enemies($fights);

        $pays = static function (EnemyFights $result, string $what) use ($rules): string {
            $amount = $what === 'xp' ? $result->stats->xp : $result->stats->supplies;

            return implode(', ', array_map(static fn (Risk $risk): string => (string) $rules->pay($risk, $amount), Risk::cases()));
        };
        $rows = array_map(static fn (EnemyFights $result): array => [
            $result->enemy->id,
            $result->enemy->role->label(),
            Targets::percent($result->winRate()),
            Targets::number($result->averageRounds(), 2),
            Targets::number($result->averageHealthLost(), 1),
            $pays($result, 'xp'),
            $pays($result, 'supplies'),
        ], $enemies);

        $risks = [];
        foreach (Risk::cases() as $risk) {
            $risks[$risk->value] = $simulator->risk($risk, $enemies);
        }
        $riskRows = array_map(static fn (RiskFights $result): array => [
            $result->risk->label(),
            Targets::percent($result->winRate),
            Targets::number($result->rounds, 2),
            Targets::number($result->healthLost, 1),
            Targets::number($result->xpPerWin, 1),
            Targets::number($result->suppliesPerWin, 1),
        ], array_values($risks));

        $this->write($this->out, sprintf(
            "\n## Fights\n\nEach enemy fought %s times from full health with Fight it out: Attack every round, no supplies, no falling back.\nRisk changes which enemies a patrol meets and what a win pays, not the fight. XP and supplies a win are at Quiet, Patrol and Hunt pay.\n\n",
            Targets::number($fights, 0),
        ));
        $this->write($this->out, self::table(
            ['Enemy', 'Role', 'Win rate', 'Rounds', 'Health lost', 'XP a win: Q, P, H', 'Supplies a win: Q, P, H'],
            $rows,
            ['left', 'left', 'right', 'right', 'right', 'right', 'right'],
        ));
        $this->write($this->out, "\nEach risk, with each enemy weighed by how often a patrol at that risk meets it:\n\n");
        $this->write($this->out, self::table(
            ['Risk', 'Win rate', 'Rounds', 'Health lost', 'XP a win', 'Supplies a win'],
            $riskRows,
            ['left', 'right', 'right', 'right', 'right', 'right'],
        ));

        $healing = HealingRules::fromBalance($balance);
        $maxHealth = $balance->int('player.max_health');

        return [
            ...array_map(static fn (RiskFights $result): TargetCheck => Targets::rounds($result), array_values($risks)),
            Targets::pay($rules, $enemies),
            Targets::fullHeal($healing->aidStationPrice($maxHealth), $risks[Risk::Patrol->value]),
        ];
    }

    /**
     * @return list<TargetCheck>
     */
    private function days(Balance $balance, Catalog $catalog, int $seed, int $days): array
    {
        $simulator = DaySimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed));
        $results = array_map(static fn (PlayStyle $style): DayResults => $simulator->run($style, $days), PlayStyle::cases());

        $rows = array_map(static fn (DayResults $result): array => [
            $result->style->label(),
            $result->style->picks(),
            Targets::percent($result->lossRate()),
            Targets::number($result->perDay($result->patrols), 1),
            Targets::number($result->perDay($result->wins), 1),
            Targets::number($result->perDay($result->xp), 0),
            Targets::number($result->perDay($result->suppliesEarned), 0),
            Targets::number($result->perDay($result->heals), 1),
            Targets::number($result->perDay($result->bandages), 1),
        ], $results);

        $this->write($this->out, sprintf(
            "\n## Days\n\n%s days per player. A careful player plays %d patrols in one sitting with no natural healing, starting at full health with %d supplies.\n"
            . "Under half health they heal to full at the aid station when their supplies cover it, at %s. In a fight they Bandage when under the low-health line, never twice in a row, and never fall back.\n"
            . "The day ends at a lost fight. Patrols to Bandages are averages for one day.\n\n",
            Targets::number($days, 0),
            $balance->int('patrol.per_day'),
            $balance->int('economy.starting_supplies'),
            self::price(HealingRules::fromBalance($balance)->aidStationSuppliesPerHealth),
        ));
        $this->write($this->out, self::table(
            ['Player', 'Picks', 'Days lost', 'Patrols', 'Wins', 'XP', 'Supplies earned', 'Aid station heals', 'Bandages'],
            $rows,
            ['left', 'left', 'right', 'right', 'right', 'right', 'right', 'right', 'right'],
        ));

        return array_values(array_filter(array_map(static fn (DayResults $result): ?TargetCheck => Targets::daysLost($result), $results)));
    }

    /**
     * The aid station's price in words, like "1 supply a point of health".
     */
    private static function price(int $suppliesPerHealth): string
    {
        return sprintf('%d %s a point of health', $suppliesPerHealth, $suppliesPerHealth === 1 ? 'supply' : 'supplies');
    }

    /**
     * The seed and counts. A count of null skips that simulator. A string is what's wrong.
     *
     * @param list<string> $args
     * @return array{seed: int, fights: int|null, days: int|null}|string
     */
    private function options(array $args): array|string
    {
        $only = null;
        $numbers = ['seed' => self::DEFAULT_SEED, 'fights' => self::DEFAULT_FIGHTS, 'days' => self::DEFAULT_DAYS];
        foreach ($args as $arg) {
            if ($arg === 'fights' || $arg === 'days') {
                if ($only !== null) {
                    return 'Give at most one of fights and days.';
                }
                $only = $arg;
                continue;
            }
            if (preg_match('/\A--(seed|fights|days)=(\d{1,10})\z/', $arg, $match) !== 1) {
                return sprintf('Unknown option: %s', $arg);
            }
            $value = (int) $match[2];
            $max = $match[1] === 'seed' ? self::MAX_SEED : self::MAX_COUNT;
            $min = $match[1] === 'seed' ? 0 : 1;
            if ($value < $min || $value > $max) {
                return sprintf('--%s must be %d to %d.', $match[1], $min, $max);
            }
            $numbers[$match[1]] = $value;
        }

        return [
            'seed' => $numbers['seed'],
            'fights' => $only === 'days' ? null : $numbers['fights'],
            'days' => $only === 'fights' ? null : $numbers['days'],
        ];
    }

    /**
     * A Markdown table.
     *
     * @param list<string> $head
     * @param list<list<string>> $rows
     * @param list<'left'|'right'> $align
     */
    private static function table(array $head, array $rows, array $align): string
    {
        $rule = array_map(static fn (string $side): string => $side === 'right' ? '---:' : '---', $align);

        return self::row($head) . self::row($rule) . implode('', array_map(self::row(...), $rows));
    }

    /**
     * @param list<string> $cells
     */
    private static function row(array $cells): string
    {
        return '| ' . implode(' | ', $cells) . " |\n";
    }

    /**
     * @param resource $stream
     */
    private function write(mixed $stream, string $text): void
    {
        fwrite($stream, $text);
    }
}
