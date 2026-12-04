<?php

declare(strict_types=1);

namespace FreeCountry\Cli;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Game\HealingRules;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Game\RandomDice;
use FreeCountry\Game\Role;
use FreeCountry\Game\Simulation\CareerResults;
use FreeCountry\Game\Simulation\CareerSimulator;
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
 * bin/simulate: run the simulators with the numbers in config/balance.php, and print the results
 * as Markdown tables, then the targets. The same seed gives the same results.
 *
 * It exits 1 when a target misses, so a script can tell.
 */
final class SimulateCommand
{
    public const DEFAULT_SEED = 1;
    public const DEFAULT_FIGHTS = 2000;
    public const DEFAULT_DAYS = 3000;
    public const DEFAULT_CAREERS = 200;

    /** The backgrounds' table plays these levels and adds them up. */
    public const BACKGROUND_LEVELS = [1, 5, 10];

    /** The no-gear table plays these levels. */
    public const NO_GEAR_LEVELS = [5, 10];

    private const SECTIONS = ['fights', 'days', 'levels', 'careers', 'backgrounds'];

    /** The largest count of fights per enemy, days per player or careers per player. */
    private const MAX_COUNT = 1000000;

    private const MAX_SEED = 2147483647;

    private const USAGE = <<<'TEXT'
        Usage: bin/simulate [fights|days|levels|careers|backgrounds] [--seed=N] [--fights=N] [--days=N] [--careers=N]

        Runs the simulators with the numbers in config/balance.php: all of them, or the one named.
        Prints the results as Markdown tables, then the targets.

          fights       The level table, each enemy from full health at level 1, and each risk at
                       every level.
          days         A careful player's days at level 1, in one sitting and in two.
          levels       A careful player's days at every level from 1 to 10, wearing Dutch's tier for
                       the level, and with no gear at levels 5 and 10.
          careers      Careful players from level 1, day after day: the day they reach each level.
          backgrounds  Each background's days at levels 1, 5 and 10.
          --seed=N     The seed for every die. The same seed gives the same results. Default 1.
          --fights=N   Fights per enemy, at each level. Default 2000.
          --days=N     Days per player, for each sitting pattern, level and background. Default 3000.
          --careers=N  Careers per player. Default 200.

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
        foreach ($options['sections'] as $section) {
            $checks = [...$checks, ...match ($section) {
                'fights' => $this->fights($balance, $catalog, $options['seed'], $options['fights']),
                'days' => $this->days($balance, $catalog, $options['seed'], $options['days']),
                'levels' => $this->levels($balance, $catalog, $options['seed'], $options['days']),
                'careers' => $this->careers($balance, $catalog, $options['seed'], $options['careers']),
                default => $this->backgrounds($balance, $catalog, $options['seed'], $options['days']),
            }];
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
     * The level table, then the fights. Each simulator rolls its own dice from the seed, so a run of
     * one section alone gives the same results as a run of all of them.
     *
     * @return list<TargetCheck>
     */
    private function fights(Balance $balance, Catalog $catalog, int $seed, int $fights): array
    {
        $this->levelTable($balance);

        $simulator = FightSimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed));
        $rules = $simulator->patrolRules();
        $enemies = $simulator->enemies($fights);

        $xp = static fn (EnemyFights $result): string => implode(', ', array_map(static fn (Risk $risk): string => (string) $rules->xp($risk, $result->stats->xp), Risk::cases()));
        $supplies = static fn (EnemyFights $result): string => implode(', ', array_map(static fn (Risk $risk): string => (string) $rules->pay($risk, $result->stats->supplies), Risk::cases()));
        $rows = array_map(static fn (EnemyFights $result): array => [
            $result->enemy->id,
            $result->enemy->role->label(),
            Targets::percent($result->winRate()),
            Targets::number($result->averageRounds(), 2),
            Targets::number($result->averageHealthLost(), 1),
            $xp($result),
            $supplies($result),
        ], $enemies);

        $risks = [];
        foreach (Risk::cases() as $risk) {
            $risks[$risk->value] = $simulator->risk($risk, $enemies);
        }

        $this->write($this->out, sprintf(
            "\n## Fights\n\nEach enemy a patrol meets, fought %s times at level 1 from full health with Fight it out: Attack every round, no supplies, no falling back.\nRisk changes which enemies a patrol meets and what a win pays, not the fight. XP and supplies a win are at Quiet, Patrol and Hunt pay.\n\n",
            Targets::number($fights, 0),
        ));
        $this->write($this->out, self::table(
            ['Enemy', 'Role', 'Win rate', 'Rounds', 'Health lost', 'XP a win: Q, P, H', 'Supplies a win: Q, P, H'],
            $rows,
            ['left', 'left', 'right', 'right', 'right', 'right', 'right'],
        ));

        $healing = HealingRules::fromBalance($balance);
        $players = PlayerRules::fromBalance($balance);
        $levels = range(1, $players->levels()->maxLevel);
        $byLevel = [];
        foreach ($levels as $level) {
            $levelSimulator = FightSimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed));
            $levelEnemies = $level === 1 ? $enemies : $levelSimulator->enemies($fights, $level);
            foreach (Risk::cases() as $risk) {
                $byLevel[$level][$risk->value] = $level === 1 ? $risks[$risk->value] : $levelSimulator->risk($risk, $levelEnemies);
            }
        }

        $this->write($this->out, "\nEach risk at every level, wearing Dutch's tier for the level, with each enemy weighed by how often a patrol at that risk meets it.\nHealth lost is a share of full health.\n\n");
        $this->write($this->out, self::table(
            ['Level', 'Win rate: Q, P, H', 'Rounds: Q, P, H', 'Health lost: Q, P, H', 'Supplies a win: Q, P, H'],
            array_map(static fn (int $level): array => [
                (string) $level,
                self::three($byLevel[$level], static fn (RiskFights $result): string => Targets::percent($result->winRate)),
                self::three($byLevel[$level], static fn (RiskFights $result): string => Targets::number($result->rounds, 2)),
                self::three($byLevel[$level], static fn (RiskFights $result): string => Targets::percent($result->shareLost)),
                self::three($byLevel[$level], static fn (RiskFights $result): string => Targets::number($result->suppliesPerWin, 1)),
            ], $levels),
            ['right', 'right', 'right', 'right', 'right'],
        ));

        $checks = [];
        foreach (Risk::cases() as $risk) {
            $checks[] = self::roundsEveryLevel($risk, array_map(static fn (array $results): RiskFights => $results[$risk->value], $byLevel));
        }
        $checks[] = Targets::pay($rules, $enemies);
        foreach ([1, $players->levels()->maxLevel] as $level) {
            $maxHealth = $players->maxHealth($level, null);
            $checks[] = Targets::fullHeal($healing->aidStationPrice($maxHealth, $maxHealth), $byLevel[$level][Risk::Patrol->value], $level);
        }

        return $checks;
    }

    /**
     * Every player in both sitting patterns, at level 1. Each run rolls its own dice from the seed,
     * so a player's results are the same whatever else runs, and the same as the tests'.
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
            "\n## Days\n\n%s days per player at level 1, one after another. A careful player plays %d patrols a day and starts each day at full health.\n"
            . "Supplies carry over from day to day: the first day starts with %d carried and an empty stash.\n"
            . "Back in town before each patrol, under half health, they heal at the aid station, %d supplies from empty to full: to full, or as far\n"
            . "as their supplies reach, paying from what they carry first, then the stash. Then they carry %d supplies, enough for %d Bandages, and\n"
            . "stash the rest, or take out what they are short. They do that at the end of the day too.\n"
            . "In a fight they Bandage when under the low-health line, never twice in a row, and never fall back. At an event they take any choice.\n"
            . "The day ends at a lost fight, which takes what they carry. The stash is safe.\n"
            . "Every number but Days lost is an average for one day.\n",
            Targets::number($days, 0),
            $perDay,
            $balance->int('economy.starting_supplies'),
            $healing->aidStationFullHeal,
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
     * Every level from 1 to the top, in one sitting, wearing Dutch's tier for the level. Then no
     * gear at a few levels, which no target checks.
     *
     * @return list<TargetCheck>
     */
    private function levels(Balance $balance, Catalog $catalog, int $seed, int $days): array
    {
        $players = PlayerRules::fromBalance($balance);
        $levels = range(1, $players->levels()->maxLevel);
        $run = static fn (PlayStyle $style, int $level, ?Loadout $loadout = null): DayResults => DaySimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed))
            ->run($style, $days, Sittings::One, $level, null, $loadout);

        $results = [];
        foreach ($levels as $level) {
            foreach (PlayStyle::cases() as $style) {
                $results[$level][$style->value] = $run($style, $level);
            }
        }

        $this->write($this->out, sprintf(
            "\n## Every level\n\n%s days per player at each level, in one sitting, played as in Days. The player wears Dutch's tier for the level, and the\nenemies grow to it. XP adds up, but the level stays. Supplies kept is what a day earned, less what heals, bandages, events and losses took.\n\n",
            Targets::number($days, 0),
        ));
        $this->write($this->out, self::table(
            ['Level', 'Tier', 'Days lost: Q, P, H', 'XP a day: Q, P, H', 'Supplies kept a day: Q, P, H', 'Rounds: Q, P, H'],
            array_map(static fn (int $level): array => [
                (string) $level,
                (string) $results[$level][PlayStyle::Patrol->value]->tier,
                self::styles($results[$level], static fn (DayResults $result): string => Targets::percent($result->lossRate())),
                self::styles($results[$level], static fn (DayResults $result): string => Targets::number($result->perDay($result->xp), 0)),
                self::styles($results[$level], static fn (DayResults $result): string => Targets::number($result->keptPerDay(), 0)),
                self::styles($results[$level], static fn (DayResults $result): string => Targets::number($result->roundsPerFight(), 2)),
            ], $levels),
            ['right', 'right', 'right', 'right', 'right', 'right'],
        ));

        $noGear = [];
        foreach (self::NO_GEAR_LEVELS as $level) {
            foreach (PlayStyle::cases() as $style) {
                $noGear[$level][$style->value] = $run($style, $level, Loadout::none());
            }
        }
        $this->write($this->out, "\nNo gear: the same, with no weapon and no armor. No target checks it.\n\n");
        $this->write($this->out, self::table(
            ['Level', 'Health', 'Attack', 'Defense', 'Days lost: Q, P, H', 'XP a day: Q, P, H'],
            array_map(static function (int $level) use ($noGear, $players): array {
                $stats = $players->stats($level, null, Loadout::none());

                return [
                    (string) $level,
                    (string) $stats->maxHealth,
                    (string) $stats->attack,
                    (string) $stats->defense,
                    self::styles($noGear[$level], static fn (DayResults $result): string => Targets::percent($result->lossRate())),
                    self::styles($noGear[$level], static fn (DayResults $result): string => Targets::number($result->perDay($result->xp), 0)),
                ];
            }, self::NO_GEAR_LEVELS),
            ['right', 'right', 'right', 'right', 'right', 'right'],
        ));

        $checks = [];
        foreach (PlayStyle::cases() as $style) {
            $byLevel = array_map(static fn (array $byStyle): DayResults => $byStyle[$style->value], $results);
            $checks[] = self::daysLostEveryLevel($style, $byLevel);
            $checks[] = Targets::noHarderThanLevelOne($style, $byLevel);
        }

        return $checks;
    }

    /**
     * Careers from level 1 for each player.
     *
     * @return list<TargetCheck>
     */
    private function careers(Balance $balance, Catalog $catalog, int $seed, int $careers): array
    {
        $results = [];
        foreach (PlayStyle::cases() as $style) {
            $results[$style->value] = CareerSimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed))->run($style, $careers);
        }
        $levels = range(2, PlayerRules::fromBalance($balance)->levels()->maxLevel);

        $this->write($this->out, sprintf(
            "\n## Careers\n\n%s careers per player, each from level 1 with no XP, played day after day as in Days, up to %d days. A win that crosses a mark\nlevels the player up on the spot, and they wear Dutch's tier for their level. The day each level is reached, on average. Day 1 is the first day.\n\n",
            Targets::number($careers, 0),
            CareerSimulator::MAX_DAYS,
        ));
        $this->write($this->out, self::table(
            ['Player', 'XP a day', 'Days lost', ...array_map(static fn (int $level): string => 'Level ' . $level, $levels)],
            array_map(static fn (CareerResults $result): array => [
                $result->style->label(),
                Targets::number($result->xpPerDay, 0),
                Targets::percent($result->lossRate),
                ...array_map(static fn (int $level): string => $result->allReached($level) ? Targets::number($result->day($level) ?? 0.0, 1) : 'not all', $levels),
            ], array_values($results)),
            ['left', 'right', 'right', ...array_map(static fn (int $level): string => 'right', $levels)],
        ));

        return Targets::career($results);
    }

    /**
     * Each background at a few levels, added up.
     *
     * @return list<TargetCheck>
     */
    private function backgrounds(Balance $balance, Catalog $catalog, int $seed, int $days): array
    {
        $results = [];
        $byStyle = [];
        foreach (Background::cases() as $background) {
            foreach (PlayStyle::cases() as $style) {
                $runs = array_map(
                    static fn (int $level): DayResults => DaySimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed))
                        ->run($style, $days, Sittings::One, $level, $background),
                    self::BACKGROUND_LEVELS,
                );
                $combined = DayResults::combine($runs);
                $results[$background->value][$style->value] = $combined;
                $byStyle[$style->value][] = $combined;
            }
        }

        $this->write($this->out, sprintf(
            "\n## Backgrounds\n\n%s days per player at each of levels %s, added up, played as in Every level. The mechanic's edge is with Dutch,\nwhom the day simulator never visits, so the mechanic's row is the game with no bonus. Moved first is fights the cop moved first in, a day.\n\n",
            Targets::number($days, 0),
            implode(', ', self::BACKGROUND_LEVELS),
        ));
        $this->write($this->out, self::table(
            ['Background', 'Days lost: Q, P, H', 'XP a day: Q, P, H', 'Supplies kept a day: Q, P, H', 'Moved first: Q, P, H'],
            array_map(static fn (Background $background): array => [
                $background->label(),
                self::styles($results[$background->value], static fn (DayResults $result): string => Targets::percent($result->lossRate())),
                self::styles($results[$background->value], static fn (DayResults $result): string => Targets::number($result->perDay($result->xp), 0)),
                self::styles($results[$background->value], static fn (DayResults $result): string => Targets::number($result->keptPerDay(), 0)),
                self::styles($results[$background->value], static fn (DayResults $result): string => Targets::number($result->perDay($result->firstMoves), 2)),
            ], Background::cases()),
            ['left', 'right', 'right', 'right', 'right'],
        ));

        $checks = [];
        foreach (PlayStyle::cases() as $style) {
            $checks = [...$checks, ...Targets::backgrounds($style, $byStyle[$style->value] ?? throw new \LogicException('No backgrounds were played.'))];
        }

        return $checks;
    }

    /**
     * The level table: the XP to reach each level, the player's numbers there wearing Dutch's tier,
     * and each enemy role's numbers against them.
     */
    private function levelTable(Balance $balance): void
    {
        $players = PlayerRules::fromBalance($balance);
        $combat = CombatRules::fromBalance($balance);
        $levels = $players->levels();

        $this->write($this->out, sprintf(
            "\n## Levels\n\nThe XP to reach each level, and the player's numbers there wearing Dutch's tier for it. A level adds %d health, %d Attack\nand %d Defense. Each role's enemies are shown as health, Attack and Defense against a player of that level.\n\n",
            $levels->step->health,
            $levels->step->attack,
            $levels->step->defense,
        ));
        $this->write($this->out, self::table(
            ['Level', 'XP', 'Health', 'Attack', 'Defense', 'Tier', ...array_map(static fn (Role $role): string => $role->label(), Role::cases())],
            array_map(static function (int $level) use ($players, $combat, $levels): array {
                $stats = $players->stats($level, null);

                return [
                    (string) $level,
                    Targets::number($levels->mark($level), 0),
                    (string) $stats->maxHealth,
                    (string) $stats->attack,
                    (string) $stats->defense,
                    (string) ($stats->loadout->tier ?? 0),
                    ...array_map(static function (Role $role) use ($combat, $level): string {
                        $enemy = $combat->enemy($role, $level);

                        return sprintf('%d, %d, %d', $enemy->health, $enemy->attack, $enemy->defense);
                    }, Role::cases()),
                ];
            }, range(1, $levels->maxLevel)),
            ['right', 'right', 'right', 'right', 'right', 'right', ...array_map(static fn (Role $role): string => 'right', Role::cases())],
        ));
        $this->write($this->out, "\nEnemy growth: against a player of each level, every enemy's health and Attack as a percent of its level 1 numbers.\nDefense stays.\n\n");
        $this->write($this->out, self::table(
            ['Level', 'Health', 'Attack'],
            array_map(static function (int $level) use ($combat): array {
                $growth = $combat->growth($level);

                return [(string) $level, $growth->healthPercent . '%', $growth->attackPercent . '%'];
            }, range(1, $levels->maxLevel)),
            ['right', 'right', 'right'],
        ));
        $this->write($this->out, "\nThe gear budget: what Dutch's weapon adds to Attack and his armor to Defense, at each tier.\n\n");
        $this->write($this->out, self::table(
            ['Tier', 'From level', 'Weapon Attack', 'Armor Defense'],
            array_map(static fn (int $tier): array => [
                (string) $tier,
                (string) $players->gear()->level($tier),
                (string) $players->gear()->tierLoadout($tier)->attack,
                (string) $players->gear()->tierLoadout($tier)->defense,
            ], range(1, $players->gear()->tiers())),
            ['right', 'right', 'right', 'right'],
        ));
    }

    /**
     * Rounds a fight at one risk, held at every level.
     *
     * @param array<int, RiskFights> $byLevel Keyed by level.
     */
    private static function roundsEveryLevel(Risk $risk, array $byLevel): TargetCheck
    {
        $rounds = array_map(static fn (RiskFights $result): float => $result->rounds, $byLevel);
        $holds = array_filter($byLevel, static fn (RiskFights $result): bool => !Targets::rounds($result)->holds) === [];

        return new TargetCheck(
            'Rounds a fight, ' . $risk->label() . ', every level',
            sprintf('%s to %s', Targets::number(Targets::ROUNDS[0], 0), Targets::number(Targets::ROUNDS[1], 0)),
            $rounds === [] ? 'none' : sprintf('%s to %s', Targets::number(min($rounds), 2), Targets::number(max($rounds), 2)),
            $rounds !== [] && $holds,
        );
    }

    /**
     * Days lost for one player, held at every level: level 1 to Phase 2's target, the others to the
     * level window, with its wider easy side.
     *
     * @param array<int, DayResults> $byLevel Keyed by level.
     */
    private static function daysLostEveryLevel(PlayStyle $style, array $byLevel): TargetCheck
    {
        $missed = [];
        foreach ($byLevel as $level => $result) {
            if (Targets::daysLost($result)?->holds !== true) {
                $missed[] = $level;
            }
        }
        $rates = array_map(static fn (DayResults $result): float => $result->lossRate(), $byLevel);
        $range = Targets::daysLostRange($style, 2);
        $first = Targets::daysLostRange($style, 1);
        $low = $rates === [] ? 0.0 : min($rates);
        $high = $rates === [] ? 0.0 : max($rates);

        return new TargetCheck(
            'Days lost, ' . $style->label() . ', every level',
            sprintf('%s to %s, and %s to %s at level 1', Targets::percent($range[0]), Targets::percent($range[1]), Targets::percent($first[0]), Targets::percent($first[1])),
            sprintf(
                '%s (level %d) to %s (level %d)%s',
                Targets::percent($low),
                (int) array_search($low, $rates, true),
                Targets::percent($high),
                (int) array_search($high, $rates, true),
                $missed === [] ? '' : ', missed at level ' . implode(', ', $missed),
            ),
            $rates !== [] && $missed === [],
        );
    }

    /**
     * One cell with a value for each risk, like "3.31, 3.68, 4.20".
     *
     * @param array<string, RiskFights> $byRisk Keyed by risk.
     * @param \Closure(RiskFights): string $value
     */
    private static function three(array $byRisk, \Closure $value): string
    {
        return implode(', ', array_map(static fn (Risk $risk): string => isset($byRisk[$risk->value]) ? $value($byRisk[$risk->value]) : '', Risk::cases()));
    }

    /**
     * One cell with a value for each play style, like "8.0%, 19.6%, 46.0%".
     *
     * @param array<string, DayResults> $byStyle Keyed by play style.
     * @param \Closure(DayResults): string $value
     */
    private static function styles(array $byStyle, \Closure $value): string
    {
        return implode(', ', array_map(static fn (PlayStyle $style): string => isset($byStyle[$style->value]) ? $value($byStyle[$style->value]) : '', PlayStyle::cases()));
    }

    /**
     * The seed, the counts and the sections to run. A string is what's wrong.
     *
     * @param list<string> $args
     * @return array{seed: int, fights: int, days: int, careers: int, sections: list<string>}|string
     */
    private function options(array $args): array|string
    {
        $only = null;
        $numbers = ['seed' => self::DEFAULT_SEED, 'fights' => self::DEFAULT_FIGHTS, 'days' => self::DEFAULT_DAYS, 'careers' => self::DEFAULT_CAREERS];
        foreach ($args as $arg) {
            if (in_array($arg, self::SECTIONS, true)) {
                if ($only !== null) {
                    return 'Give at most one of ' . implode(', ', self::SECTIONS) . '.';
                }
                $only = $arg;
                continue;
            }
            if (preg_match('/\A--(seed|fights|days|careers)=(\d{1,10})\z/', $arg, $match) !== 1) {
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

        return [...$numbers, 'sections' => $only === null ? self::SECTIONS : [$only]];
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
