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
use FreeCountry\Game\Simulation\Sittings;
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
          days        Only the day simulator: a careful player's days, in one sitting and in two.
          --seed=N    The seed for every die. The same seed gives the same results. Default 1.
          --fights=N  Fights per enemy. Default 5000.
          --days=N    Days per player, in each sitting pattern. Default 10000.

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
     * Every player in both sitting patterns. Each run rolls its own dice from the seed, so a
     * player's results are the same whatever else runs, and the same as the tests'.
     *
     * @return list<TargetCheck>
     */
    private function days(Balance $balance, Catalog $catalog, int $seed, int $days): array
    {
        $healing = HealingRules::fromBalance($balance);
        $perDay = $balance->int('patrol.per_day');
        $maxHealth = $balance->int('player.max_health');
        $reserve = DaySimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed))->reserve();

        $this->write($this->out, sprintf(
            "\n## Days\n\n%s days per player, one after another. A careful player plays %d patrols a day and starts each day at full health.\n"
            . "Supplies carry over from day to day: the first day starts with %d carried and an empty stash.\n"
            . "Back in town before each patrol, under half health, they heal at the aid station at %s: to full, or as far as their supplies reach,\n"
            . "paying from what they carry first, then the stash. Then they carry %d supplies, enough for %d Bandages, and stash the rest,\n"
            . "or take out what they are short. They do that at the end of the day too.\n"
            . "In a fight they Bandage when under the low-health line, never twice in a row, and never fall back.\n"
            . "The day ends at a lost fight, which takes what they carry. The stash is safe.\n"
            . "Every number but Days lost is an average for one day.\n",
            Targets::number($days, 0),
            $perDay,
            $balance->int('economy.starting_supplies'),
            self::price($healing->aidStationSuppliesPerHealth),
            $reserve,
            DaySimulator::BANDAGE_RESERVE,
        ));

        $checks = [];
        foreach (Sittings::cases() as $sittings) {
            $results = array_map(
                static fn (PlayStyle $style): DayResults => DaySimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed))->run($style, $days, $sittings),
                PlayStyle::cases(),
            );

            $second = $sittings->secondStartsAt($perDay);
            $this->write($this->out, "\n### " . $sittings->label() . "\n\n" . ($second === null
                ? sprintf("All %d patrols in one sitting, with no natural healing: the worst case. The targets use it.\n\n", $perDay)
                : sprintf(
                    "Patrols 1 to %d, then %d to %d, %d minutes later. In between, natural healing brings back up to %d health.\n\n",
                    $second - 1,
                    $second,
                    $perDay,
                    Sittings::GAP_MINUTES,
                    min($maxHealth, $healing->naturalHealing(Sittings::GAP_MINUTES * 60, $maxHealth)),
                )));
            $this->write($this->out, self::table(
                ['Player', 'Picks', 'Days lost', 'Patrols', 'Wins', 'XP', 'Aid station heals', 'Bandages'],
                array_map(static fn (DayResults $result): array => [
                    $result->style->label(),
                    $result->style->picks(),
                    Targets::percent($result->lossRate()),
                    Targets::number($result->perDay($result->patrols), 1),
                    Targets::number($result->perDay($result->wins), 1),
                    Targets::number($result->perDay($result->xp), 0),
                    Targets::number($result->perDay($result->heals), 1),
                    Targets::number($result->perDay($result->bandages), 1),
                ], $results),
                ['left', 'left', 'right', 'right', 'right', 'right', 'right', 'right'],
            ));
            $this->write($this->out, "\nSupplies. Earned is from wins and events. Lost is what events and lost fights took.\n\n");
            $this->write($this->out, self::table(
                ['Player', 'Earned', 'Aid station', 'Bandages', 'Lost', "Carried at day's end", 'Stash growth'],
                array_map(static fn (DayResults $result): array => [
                    $result->style->label(),
                    Targets::number($result->perDay($result->suppliesEarned), 0),
                    Targets::number($result->perDay($result->healCost), 0),
                    Targets::number($result->perDay($result->bandageCost), 0),
                    Targets::number($result->perDay($result->suppliesLost), 0),
                    Targets::number($result->perDay($result->carriedAtEnd), 0),
                    Targets::number($result->perDay($result->stashGrowth), 0),
                ], $results),
                ['left', 'right', 'right', 'right', 'right', 'right', 'right'],
            ));

            foreach ($results as $result) {
                $check = Targets::daysLost($result);
                if ($check !== null) {
                    $checks[] = $check;
                }
            }
        }

        return $checks;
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
