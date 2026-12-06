<?php

declare(strict_types=1);

namespace FreeCountry\Cli;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\SignatureMove;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\HealingRules;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Game\RandomDice;
use FreeCountry\Game\Role;
use FreeCountry\Game\Shop\ShopRules;
use FreeCountry\Game\Simulation\BoardResults;
use FreeCountry\Game\Simulation\CarefulGear;
use FreeCountry\Game\Simulation\CareerResults;
use FreeCountry\Game\Simulation\CareerSimulator;
use FreeCountry\Game\Simulation\DayResults;
use FreeCountry\Game\Simulation\DaySimulator;
use FreeCountry\Game\Simulation\EnemyFights;
use FreeCountry\Game\Simulation\FightPlan;
use FreeCountry\Game\Simulation\FightSimulator;
use FreeCountry\Game\Simulation\PlayStyle;
use FreeCountry\Game\Simulation\RiskFights;
use FreeCountry\Game\Simulation\RunPace;
use FreeCountry\Game\Simulation\RunPlay;
use FreeCountry\Game\Simulation\RunResults;
use FreeCountry\Game\Simulation\RunSimulator;
use FreeCountry\Game\Simulation\Sittings;
use FreeCountry\Game\Simulation\StoryResults;
use FreeCountry\Game\Simulation\TargetCheck;
use FreeCountry\Game\Simulation\Targets;
use FreeCountry\Game\Story\BossRun;
use FreeCountry\Game\Story\StoryRules;

/**
 * bin/simulate: run the simulators with the numbers in config/balance.php, and print the results
 * as Markdown tables, then the targets. The same seed gives the same results.
 *
 * It exits 1 when a target misses, so a script can tell. A target out of reach (TargetCheck) shows
 * as such and doesn't count as a miss.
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

    /** The gear table plays these levels: what a drop and each kit grade do there. */
    public const GEAR_LEVELS = [1, 5, 10];

    private const SECTIONS = ['fights', 'days', 'levels', 'runs', 'careers', 'backgrounds', 'gear'];

    /** The largest count of fights per enemy, days per player or careers per player. */
    private const MAX_COUNT = 1000000;

    private const MAX_SEED = 2147483647;

    private const USAGE = <<<'TEXT'
        Usage: bin/simulate [fights|days|levels|runs|careers|backgrounds|gear] [--seed=N] [--fights=N] [--days=N] [--careers=N]

        Runs the simulators with the numbers in config/balance.php: all of them, or the one named.
        Prints the results as Markdown tables, then the targets.

          fights       The level table, the gear and Dutch's prices, each enemy from full health at
                       level 1, and each risk at every level.
          days         A careful player's days at level 1, in one sitting and in two.
          levels       A careful player's days at every level from 1 to 10, wearing Dutch's weapon,
                       armor and the best kit for the level, what Take cover saves them and when
                       they take it, and with no gear at levels 5 and 10.
          runs         The bosses, and each boss run played whole by a careful player at the boss's
                       level, with no background and with each: how often it is won and where it
                       is lost, and the same for a player who ignores the warnings, bandages
                       earlier while the guard fires, or is a level under. Then freed Columbus:
                       days at the top level against holdouts, next to the same days before City
                       Hall.
          careers      Careful players from level 1, day after day, buying their gear from Dutch:
                       the day they reach each level and wear each tier's gear, what they spend,
                       the same with drops, the drops they find in each tier, and the story pace:
                       the day each set of story events is found against the day its step's level
                       comes, and how often and how long a briefing waits for its set, the days
                       each boss run takes and the day Columbus is freed. Then the safehouse
                       board: how often each job is done, and the whole board.
          backgrounds  Each background's days at levels 1, 5 and 10.
          gear         What a drop and each kit grade do to a careful player's days at levels 1, 5
                       and 10.
          --seed=N     The seed for every die. The same seed gives the same results. Default 1.
          --fights=N   Fights per enemy, at each level, and runs of each boss run per player.
                       Default 2000.
          --days=N     Days per player, for each sitting pattern, level and background, and
                       before and after City Hall. Default 3000.
          --careers=N  Careers per player. Default 200.

        Exits 1 when a target misses. A target out of reach doesn't count.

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
                'runs' => $this->runs($balance, $catalog, $options['seed'], $options['fights'], $options['days']),
                'careers' => $this->careers($balance, $catalog, $options['seed'], $options['careers']),
                'backgrounds' => $this->backgrounds($balance, $catalog, $options['seed'], $options['days']),
                default => $this->gear($balance, $catalog, $options['seed'], $options['days']),
            }];
        }

        $this->write($this->out, "\n## Targets\n\n" . self::table(
            ['Target', 'Goal', 'Result', 'Holds'],
            array_map(static fn (TargetCheck $check): array => [$check->target, $check->goal, $check->result, $check->verdict()], $checks),
            ['left', 'left', 'right', 'left'],
        ));
        if (array_filter($checks, static fn (TargetCheck $check): bool => !$check->holds && $check->outOfReach) !== []) {
            $this->write($this->out, "\nOut of reach: no number the game's content allows gets there. docs/decisions.md says why, and what would.\n");
        }

        $missed = array_filter($checks, static fn (TargetCheck $check): bool => $check->missed());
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
        $this->levelTable($balance, $catalog);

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

        $this->write($this->out, "\nEach risk at every level, wearing Dutch's weapon, armor and the best kit for the level, with each enemy weighed by how often\na patrol at that risk meets it. Health lost is a share of full health.\n\n");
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
            . "In a fight they Bandage when under the low-health line, never twice in a row, and never fall back. Otherwise they Attack, Aim or\n"
            . "Take cover by their fight plan: the move that leaves them the most health on average, with a loss counted as %d%% of full\n"
            . "health below nothing (decision 46). They aim only with a scope. At an event they take any choice.\n"
            . "The day ends at a lost fight, which takes what they carry. The stash is safe.\n"
            . "Every number but Days lost is an average for one day.\n",
            Targets::number($days, 0),
            $perDay,
            $balance->int('economy.starting_supplies'),
            $healing->aidStationFullHeal,
            $reserve,
            DaySimulator::BANDAGE_RESERVE,
            FightPlan::LOSS_PERCENT,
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
     * Every level from 1 to the top, in one sitting, wearing Dutch's weapon, armor and the best kit
     * for the level. Then no gear at a few levels, which no target checks.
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
            "\n## Every level\n\n%s days per player at each level, in one sitting, played as in Days. The player wears Dutch's weapon and armor for the level\nand the best kit for it (decision 44), and the enemies grow to it. XP adds up, but the level stays. Supplies kept is what a day earned, less\nwhat heals, bandages, events and losses took.\n\n",
            Targets::number($days, 0),
        ));
        $armory = Armory::fromBalance($balance, $catalog);
        $this->write($this->out, self::table(
            ['Level', 'Tier', 'Kit', 'Days lost: Q, P, H', 'XP a day: Q, P, H', 'Supplies kept a day: Q, P, H', 'Rounds: Q, P, H'],
            array_map(static fn (int $level): array => [
                (string) $level,
                (string) $results[$level][PlayStyle::Patrol->value]->tier,
                self::kitName(CarefulGear::kit($armory, $level)),
                self::styles($results[$level], static fn (DayResults $result): string => Targets::percent($result->lossRate())),
                self::styles($results[$level], static fn (DayResults $result): string => Targets::number($result->perDay($result->xp), 0)),
                self::styles($results[$level], static fn (DayResults $result): string => Targets::number($result->keptPerDay(), 0)),
                self::styles($results[$level], static fn (DayResults $result): string => Targets::number($result->roundsPerFight(), 2)),
            ], $levels),
            ['right', 'right', 'left', 'right', 'right', 'right', 'right'],
        ));

        $withoutCover = [];
        foreach ($levels as $level) {
            foreach (PlayStyle::cases() as $style) {
                $withoutCover[$level][$style->value] = DaySimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed))
                    ->withoutCover()
                    ->run($style, $days, Sittings::One, $level);
            }
        }
        $this->write($this->out, "\nTake cover (decision 46): the same players, and the same players if they never took cover. Saved is the days lost that cover\n"
            . "saves, in points. Fights is the share of fights they take cover in. Then how often they take cover when they pick a move, under half\n"
            . "health and at half or more, Bandages aside, and their average health when they do, in percent of full health.\n\n");
        $this->write($this->out, self::table(
            ['Level', 'Days lost without cover: Q, P, H', 'Saved: Q, P, H', 'Fights: Q, P, H', 'Under half: Q, P, H', 'Half or more: Q, P, H', 'Health: Q, P, H'],
            array_map(static function (int $level) use ($results, $withoutCover): array {
                $saved = static function (DayResults $result) use ($withoutCover, $level): string {
                    $without = $withoutCover[$level][$result->style->value] ?? throw new \LogicException('Every style played without cover.');

                    return sprintf('%+.1f', 100 * ($without->lossRate() - $result->lossRate()));
                };

                return [
                    (string) $level,
                    self::styles($withoutCover[$level], static fn (DayResults $result): string => Targets::percent($result->lossRate())),
                    self::styles($results[$level], $saved),
                    self::styles($results[$level], static fn (DayResults $result): string => Targets::percent($result->coverFightShare())),
                    self::styles($results[$level], static fn (DayResults $result): string => Targets::percent($result->coverRate(true))),
                    self::styles($results[$level], static fn (DayResults $result): string => Targets::percent($result->coverRate(false))),
                    self::styles($results[$level], static fn (DayResults $result): string => Targets::number($result->coverHealthPercent() ?? 0.0, 0)),
                ];
            }, $levels),
            ['right', 'right', 'right', 'right', 'right', 'right', 'right'],
        ));

        $noGear = [];
        foreach (self::NO_GEAR_LEVELS as $level) {
            foreach (PlayStyle::cases() as $style) {
                $noGear[$level][$style->value] = $run($style, $level, Loadout::none());
            }
        }
        $this->write($this->out, "\nNo gear: the same, with no weapon, no armor and no kit. No target checks it.\n\n");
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
     * The bosses, with their own numbers (decision 66), then each boss run played whole by the run
     * simulator (decisions 48 and 49), $count times for each player: the careful player with no
     * background and with each, the one who plays the signature move the other way, and the careful
     * player a level under. Then freed Columbus: $days days at the top level against holdouts, next
     * to the same days before City Hall (decisions 63 and 65).
     *
     * @return list<TargetCheck>
     */
    private function runs(Balance $balance, Catalog $catalog, int $seed, int $count, int $days): array
    {
        $simulator = static fn (): RunSimulator => RunSimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed));
        $runs = $simulator();
        $bosses = $runs->bosses();
        $story = $runs->story();
        $combat = CombatRules::fromBalance($balance);
        $armory = Armory::fromBalance($balance, $catalog);
        $gearText = static function (string $id) use ($armory): string {
            $item = $armory->find($id);

            return $item === null ? $id : sprintf('%s: %s, level %d', $id, $item->slot === Slot::Weapon ? sprintf('%+d Attack', $item->attack) : sprintf('%+d Defense', $item->defense), $item->level);
        };

        $this->write($this->out, "\n## Boss runs\n\nThe bosses (decisions 48 and 66). A run's two guards are their roles' numbers grown to the run's level, as on patrol, at the run's\n"
            . "guard share of their health and Attack, and pay nothing. A boss keeps its own numbers. Only a win pays (decision 62): the boss's XP and\n"
            . "supplies, the boss gear and a second wind. Numbers are health, Attack and Defense.\n\n");
        $this->write($this->out, self::table(
            ['Run', 'Level', 'Guard share', 'Guards', 'Boss', 'Win: XP, supplies', 'Signature move', 'Boss gear'],
            array_map(static function (BossRun $run) use ($story, $bosses, $combat, $catalog, $gearText): array {
                $level = $story->runLevel($run);
                $boss = $bosses->boss($run);
                $guards = array_map(static function (string $id) use ($combat, $catalog, $level, $bosses, $run): string {
                    $enemy = $combat->enemy($catalog->enemy($id)->role, $level)->share($bosses->guardPercent($run));

                    return sprintf('%s %d, %d, %d', $id, $enemy->health, $enemy->attack, $enemy->defense);
                }, $run->guards);

                return [
                    $run->id,
                    (string) $level,
                    sprintf('%d%%', $bosses->guardPercent($run)),
                    implode('; ', $guards),
                    sprintf('%s %d, %d, %d', $run->boss, $boss->health, $boss->attack, $boss->defense),
                    sprintf('%d, %d', $boss->xp, $boss->supplies),
                    $run->signature->value,
                    $gearText($run->gear),
                ];
            }, $runs->runs()),
            ['left', 'right', 'right', 'left', 'left', 'right', 'left', 'left'],
        ));

        $moves = [];
        foreach ($runs->runs() as $run) {
            $signature = $bosses->signature($run);
            $moves[$run->signature->value] = match ($run->signature) {
                SignatureMove::WarnedStrike => sprintf(
                    'warned-strike: on %d%% of the boss\'s turns it warns, in place of its attack, and on its next turn it strikes: a hit that can\'t miss, '
                    . 'with %d%% of a hit\'s damage. Take cover on that round blocks %d%% of it.',
                    $signature->warnPercent,
                    $signature->strikePercent,
                    $signature->coverBlockPercent,
                ),
                SignatureMove::ExtraGuard => sprintf(
                    'extra-guard: the first time the boss is under %d%% of its full health on its turn, it calls a guard, once a fight. For %d rounds '
                    . 'the guard fires too, %d a round, a hit that can\'t miss and that cover doesn\'t stop. Then it leaves. It can\'t be targeted.',
                    $signature->belowPercent,
                    $signature->guardRounds,
                    $signature->guardDamage,
                ),
            };
        }
        $this->write($this->out, "\n" . implode("\n", array_map(static fn (string $line): string => wordwrap($line, 140, "\n"), $moves)) . "\n");

        $this->write($this->out, sprintf(
            "\n%s runs of each boss run per player, each from full health, played whole by the game's own fight code: the two guards, then the boss,\n"
            . "back to back (decision 49). Health carries from fight to fight, Bandages work and cost supplies, and Fall back is off. The careful player\n"
            . "starts at the boss's level in Dutch's weapon and armor for it and the best kit (decision 44), with each earlier run's boss gear on where\n"
            . "it beats Dutch's (decision 51), carrying %d bandages' worth of supplies. They play each fight by its fight plan (decision 46) and the\n"
            . "bandage rule, and Take cover on a warned round. Lost to is the share of all runs lost in each fight. Health left is after a win, in\n"
            . "percent of full health. Bandages and Rounds are a run's, on average.\n\n",
            Targets::number($count, 0),
            RunSimulator::BANDAGES,
        ));
        $careful = [];
        $ignores = [];
        $rows = [];
        foreach ($runs->runs() as $run) {
            $players = [[RunPlay::Careful, null, 0]];
            foreach (Background::cases() as $background) {
                $players[] = [RunPlay::Careful, $background, 0];
            }
            foreach ([RunPlay::IgnoresWarnings, RunPlay::EarlyBandage] as $play) {
                if ($play->meets($run->signature)) {
                    $players[] = [$play, null, 0];
                }
            }
            $players[] = [RunPlay::Careful, null, -1];

            foreach ($players as [$play, $background, $offset]) {
                $result = $simulator()->many($run, $count, $background, $offset, $play);
                if ($play === RunPlay::Careful && $offset === 0) {
                    $careful[$run->id][] = $result;
                }
                if ($play === RunPlay::IgnoresWarnings) {
                    $ignores[$run->id] = $result;
                }
                $maxHealth = $runs->stats($run, $background, $offset)->maxHealth;
                $rows[] = [
                    $run->id,
                    implode(', ', array_filter(
                        [$play->label(), $background === null ? null : strtolower($background->label()), $offset === 0 ? null : 'a level under'],
                        static fn (?string $part): bool => $part !== null,
                    )),
                    (string) $result->level,
                    Targets::percent($result->winRate()),
                    implode(', ', array_map(static fn (int $fight): string => Targets::percent($result->lostRate($fight)), range(0, BossRun::FIGHTS - 1))),
                    Targets::number($result->healthLeft($maxHealth), 0),
                    Targets::number($result->bandagesPerRun(), 2),
                    Targets::number($result->roundsPerRun(), 1),
                ];
            }
        }
        $this->write($this->out, self::table(
            ['Run', 'Player', 'Level', 'Won', 'Lost to: guard 1, guard 2, boss', 'Health left', 'Bandages', 'Rounds'],
            $rows,
            ['left', 'left', 'right', 'right', 'right', 'right', 'right', 'right'],
        ));

        $all = $runs->runs();
        $first = $all[0] ?? throw new \LogicException('config/story.php records no boss run.');
        $last = $all[count($all) - 1];
        $level = PlayerRules::fromBalance($balance)->levels()->maxLevel;
        $before = $runs->loadout($last, $level);
        $won = $armory->find($last->gear);
        $after = $won === null ? $before : $before->with($won);
        $holdouts = $bosses->holdouts;
        $was = [];
        $now = [];
        foreach (PlayStyle::cases() as $style) {
            $was[$style->value] = DaySimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed))->run($style, $days, Sittings::One, $level, null, $before);
            $now[$style->value] = DaySimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed))->run($style, $days, Sittings::One, $level, null, $after, true);
        }
        $this->write($this->out, sprintf(
            "\n### Freed Columbus\n\n%s days per player at level %d, in one sitting, played as in Every level, before City Hall and in freed Columbus (decisions 63 and 65).\n"
            . "Before, the player wears Dutch's weapon and armor for the level and the best kit, with %s's gear where it beats Dutch's. In freed Columbus\n"
            . "they wear %s's gear too, and every patrol fight is a holdout: the same enemies at %d%% of their health and Attack, paying %d%% of what\n"
            . "they pay at the risk. Supplies are what a day earned. Change is freed Columbus against before.\n\n",
            Targets::number($days, 0),
            $level,
            $first->id,
            $last->id,
            $holdouts->fightPercent,
            $holdouts->payPercent,
        ));
        $change = static fn (float $now, float $was): string => $was > 0 ? sprintf('%+.1f%%', 100 * ($now / $was - 1)) : 'none';
        $this->write($this->out, self::table(
            ['Player', 'Days lost: before, freed', 'XP a day: before, freed', 'Change', 'Supplies a day: before, freed', 'Change'],
            array_map(static function (PlayStyle $style) use ($was, $now, $change): array {
                $before = $was[$style->value];
                $after = $now[$style->value];

                return [
                    $style->label(),
                    sprintf('%s, %s', Targets::percent($before->lossRate()), Targets::percent($after->lossRate())),
                    sprintf('%s, %s', Targets::number($before->perDay($before->xp), 0), Targets::number($after->perDay($after->xp), 0)),
                    $change($after->perDay($after->xp), $before->perDay($before->xp)),
                    sprintf('%s, %s', Targets::number($before->perDay($before->suppliesEarned), 0), Targets::number($after->perDay($after->suppliesEarned), 0)),
                    $change($after->perDay($after->suppliesEarned), $before->perDay($before->suppliesEarned)),
                ];
            }, PlayStyle::cases()),
            ['left', 'right', 'right', 'right', 'right', 'right'],
        ));

        return [
            ...Targets::bosses($story, $bosses, $combat, $catalog, $level),
            ...Targets::runs($careful),
            ...Targets::warnings($careful, $ignores),
            ...Targets::holdouts($was, $now),
        ];
    }

    /**
     * Careers from level 1 for each player: buying all their gear from Dutch, as the targets
     * assume, then the same with drops.
     *
     * @return list<TargetCheck>
     */
    private function careers(Balance $balance, Catalog $catalog, int $seed, int $careers): array
    {
        $simulator = static fn (): CareerSimulator => CareerSimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed));
        $results = [];
        $withDrops = [];
        foreach (PlayStyle::cases() as $style) {
            $results[$style->value] = $simulator()->run($style, $careers, null, CareerSimulator::MAX_DAYS, false);
            $withDrops[$style->value] = $simulator()->run($style, $careers);
        }
        $mechanic = $simulator()->run(PlayStyle::Patrol, $careers, Background::Mechanic, CareerSimulator::MAX_DAYS, false);
        $players = PlayerRules::fromBalance($balance);
        $levels = range(2, $players->levels()->maxLevel);
        $armory = Armory::fromBalance($balance, $catalog);
        $gear = $armory->rules();
        $shop = ShopRules::fromBalance($balance, $gear);
        $days = DaySimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed));

        $this->write($this->out, sprintf(
            "\n## Careers\n\n%s careers per player, each from level 1 with no XP, in Dutch's tier 1 weapon and armor and %d supplies, played day after\n"
            . "day as in Days, up to %d days. A win that crosses a mark levels the player up on the spot. Back in town, after the aid station, they shop\n"
            . "at Dutch's: the tier's weapon, then its armor, then the best kit for their level, each when it beats what they wear and leaves them %d\n"
            . "supplies, a full heal and their Bandages. They pay from what they carry first, then the stash, and sell what comes off. These careers find\n"
            . "no drops: they buy all their gear from Dutch, as the targets assume (decision 44). The day each level is reached, on average. Day 1 is the\n"
            . "first day.\n\n",
            Targets::number($careers, 0),
            $balance->int('economy.starting_supplies'),
            CareerSimulator::MAX_DAYS,
            $days->keep(),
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

        $tiers = range(2, $gear->tiers());
        $this->write($this->out, "\nDutch's gear: the day each new tier's level is reached, and the day the player first wears its weapon and its armor, on average.\nAfter is how many days later, on average over the careers.\n\n");
        $rows = [];
        foreach ($results as $result) {
            foreach ($tiers as $tier) {
                $level = $gear->tierLevel($tier);
                $rows[] = [
                    $result->style->label(),
                    sprintf('%d (level %d)', $tier, $level),
                    Targets::number($result->day($level) ?? 0.0, 1),
                    Targets::number($result->weaponDay[$tier] ?? INF, 1),
                    Targets::number($result->armorDay[$tier] ?? INF, 1),
                    sprintf('%s, %s', Targets::number($result->weaponLag[$tier] ?? INF, 1), Targets::number($result->armorLag[$tier] ?? INF, 1)),
                ];
            }
        }
        $this->write($this->out, self::table(
            ['Player', 'Tier', 'Level reached', 'Weapon worn', 'Armor worn', 'After: weapon, armor'],
            $rows,
            ['left', 'left', 'right', 'right', 'right', 'right'],
        ));

        $kitLevels = CarefulGear::kitLevels($armory);
        $this->write($this->out, "\nThe best kit: days from each level where it changes to the day the player first wears it, on average.\n\n");
        $this->write($this->out, self::table(
            ['Player', ...array_map(static fn (int $level): string => sprintf('Level %d: %s', $level, self::kitName(CarefulGear::kit($armory, $level))), $kitLevels)],
            array_map(static fn (CareerResults $result): array => [
                $result->style->label(),
                ...array_map(static fn (int $level): string => Targets::number($result->kitLag[$level] ?? INF, 1), $kitLevels),
            ], array_values($results)),
            ['left', ...array_map(static fn (int $level): string => 'right', $kitLevels)],
        ));

        $this->write($this->out, sprintf(
            "\nSupplies, a career, on average. Kept is what the days earned, less what heals, bandages, events and losses took. Dutch pays %d%% of his\nprice for what comes off. Spent is the share of what they kept and sold that went to Dutch. The mechanic pays %d%% less and gets %d%% more.\n\n",
            $shop->sellPercent,
            $players->bonuses()->tradePercent(Background::Mechanic),
            $players->bonuses()->tradePercent(Background::Mechanic),
        ));
        $supplies = [...array_values($results), $mechanic];
        $this->write($this->out, self::table(
            ['Player', 'Kept a day', 'Kept', "Spent at Dutch's", 'Dutch paid', 'Items bought', 'Spent'],
            array_map(static fn (CareerResults $result): array => [
                $result->style->label() . ($result->background === null ? '' : ', ' . strtolower($result->background->label())),
                Targets::number($result->keptPerDay, 0),
                Targets::number($result->kept, 0),
                Targets::number($result->spent, 0),
                Targets::number($result->sold, 0),
                Targets::number($result->bought, 1),
                Targets::percent($result->spentShare()),
            ], $supplies),
            ['left', 'right', 'right', 'right', 'right', 'right', 'right'],
        ));

        $this->write($this->out, sprintf(
            "\nThe captured piece: %d times Dutch's price for its slot at its tier, and how many days of what a careful player keeps it costs.\n\n",
            $shop->capturedTimes,
        ));
        $this->write($this->out, self::table(
            ['Tier', 'Weapon', 'Armor', 'Days of savings: Q, P, H'],
            array_map(static function (int $tier) use ($armory, $shop, $results): array {
                $weapon = $shop->buyPrice($armory->drop(Faction::Russia, Slot::Weapon, $tier), 0);
                $armor = $shop->buyPrice($armory->drop(Faction::Russia, Slot::Armor, $tier), 0);

                return [
                    (string) $tier,
                    Targets::number($weapon, 0),
                    Targets::number($armor, 0),
                    implode(', ', array_map(
                        static fn (CareerResults $result): string => $result->keptPerDay > 0 ? Targets::number(min($weapon, $armor) / $result->keptPerDay, 1) : 'never',
                        array_values($results),
                    )),
                ];
            }, range(1, $gear->tiers())),
            ['right', 'right', 'right', 'right'],
        ));

        $this->write($this->out, sprintf(
            "\nWith drops, as in the game: one win in %s on Quiet, %s on Patrol and %s on Hunt drops the beaten enemy's side's weapon or armor at the\n"
            . "tier for the player's level. They wear a drop that beats what they wear, sell what comes off, and sell the drops they don't wear. A drop\n"
            . "is one better than Dutch's piece, so it stands in for his next tier's too. After is days from each tier's level to wearing its weapon and\n"
            . "armor, bought or dropped.\n\n",
            Targets::number($gear->dropOneIn(Risk::Quiet), 0),
            Targets::number($gear->dropOneIn(Risk::Patrol), 0),
            Targets::number($gear->dropOneIn(Risk::Hunt), 0),
        ));
        $this->write($this->out, self::table(
            ['Player', 'Days lost', 'Level 10', 'Drops worn', 'Drops sold', 'Items bought', "Spent at Dutch's", 'Dutch paid', ...array_map(static fn (int $tier): string => sprintf('After, tier %d', $tier), $tiers)],
            array_map(static fn (CareerResults $result): array => [
                $result->style->label(),
                Targets::percent($result->lossRate),
                $result->allReached($players->levels()->maxLevel) ? Targets::number($result->day($players->levels()->maxLevel) ?? 0.0, 1) : 'not all',
                Targets::number($result->dropsWorn, 1),
                Targets::number($result->dropsSold, 1),
                Targets::number($result->bought, 1),
                Targets::number($result->spent, 0),
                Targets::number($result->sold, 0),
                ...array_map(static fn (int $tier): string => sprintf('%s, %s', Targets::number($result->weaponLag[$tier] ?? INF, 1), Targets::number($result->armorLag[$tier] ?? INF, 1)), $tiers),
            ], array_values($withDrops)),
            ['left', 'right', 'right', 'right', 'right', 'right', 'right', 'right', ...array_map(static fn (int $tier): string => 'right', $tiers)],
        ));

        $allTiers = range(1, $gear->tiers());
        $this->write($this->out, sprintf(
            "\nDrops: what a career finds in each tier, on average, while the player's level is in it, counting every win's chance. Tier %d counts only\nuntil level %d, where a career ends.\n\n",
            $gear->tiers(),
            $players->levels()->maxLevel,
        ));
        $this->write($this->out, self::table(
            ['Player', ...array_map(static fn (int $tier): string => 'Tier ' . $tier, $allTiers), 'In all', 'A day', 'Days between'],
            array_map(static fn (CareerResults $result): array => [
                $result->style->label(),
                ...array_map(static fn (int $tier): string => Targets::number($result->dropsIn($tier), 2), $allTiers),
                Targets::number(array_sum($result->drops), 2),
                Targets::number($result->dropsPerDay, 3),
                $result->dropsPerDay > 0 ? Targets::number(1 / $result->dropsPerDay, 1) : 'none',
            ], array_values($results)),
            ['left', ...array_map(static fn (int $tier): string => 'right', $allTiers), 'right', 'right', 'right'],
        ));

        $this->storyPace(StoryRules::fromBalance($balance, $catalog->story()), $balance->int('patrol.per_day'), $results);
        $board = BoardRules::fromBalance($balance, $catalog->story());
        $this->boardPace($board, $results);

        return [
            ...Targets::career($results),
            ...Targets::prices($results, $shop, $armory),
            ...Targets::drops($results, $gear->tiers()),
            ...Targets::story($results),
            ...Targets::runPace($results),
            ...Targets::board($results, $board->windEvery),
        ];
    }

    /**
     * The safehouse board in the careers that buy from Dutch: how often each job is done on the days
     * it is up, then the whole board, the second wind's pace, and what the jobs pay.
     *
     * @param array<string, CareerResults> $results Keyed by play style.
     */
    private function boardPace(BoardRules $rules, array $results): void
    {
        $boards = [];
        foreach ($results as $result) {
            if ($result->board !== null) {
                $boards[$result->style->label()] = $result->board;
            }
        }
        if ($boards === []) {
            return;
        }

        $this->write($this->out, sprintf(
            "\nThe safehouse board, in the careers above (decisions 52 and 53). Each game day puts up %d of the %d jobs, the same for everyone,\n"
            . "and each job counts that day only. Done is the share of the days a job was up that it was done. The careful player plays as before.\n"
            . "When an open job asks for a move, they make it once a fight until it is done: an aimed shot, a steady shot, a fight with no\n"
            . "Bandage. They never use a second wind. The board counts the days with no boss run: a lost run ends the day before its first\n"
            . "patrol, so the board can't fill. Days a career it leaves out, on average: %s.\n\n",
            $rules->boardSize,
            count($rules->jobs()),
            implode(', ', array_map(
                static fn (string $label, BoardResults $board): string => sprintf('%s %s', $label, Targets::number($board->runDays, 1)),
                array_keys($boards),
                array_values($boards),
            )),
        ));
        $this->write($this->out, self::table(
            ['Job', 'Count', 'Pays', ...array_map(static fn (string $label): string => 'Done, ' . $label, array_keys($boards))],
            array_map(static fn (string $job): array => [
                $job,
                (string) $rules->count($job),
                (string) $rules->pay($job),
                ...array_map(static fn (BoardResults $board): string => Targets::percent($board->rate($job)), array_values($boards)),
            ], array_keys($rules->jobs())),
            ['left', 'right', 'right', ...array_map(static fn (string $label): string => 'right', array_keys($boards))],
        ));

        $this->write($this->out, sprintf(
            "\nThe whole board, and the second wind. Every %d full boards give one, and a player holds %d at most. Every is the days from one\n"
            . "second wind to the next, once a player plays every day: a career is too short to show it. Pay is what the jobs paid a day, on\n"
            . "average, and Of earned is that against what the day earned besides. Saved is what second winds would save if a player used every\n"
            . "one, for information only: one lost day each, so the second winds a week over the lost days a week, at most all of them.\n\n",
            $rules->windEvery,
            $rules->windsHeld,
        ));
        $this->write($this->out, self::table(
            ['Player', 'Full board', 'Second wind every', 'Pay a day', 'Of earned', 'Lost days a week', 'Second winds a week', 'Saved'],
            array_map(static fn (string $label, BoardResults $board): array => [
                $label,
                Targets::percent($board->fullRate),
                Targets::number($board->daysBetweenWinds($rules->windEvery), 1) . ' days',
                Targets::number($board->payPerDay, 1),
                Targets::percent($board->payShare()),
                Targets::number($board->lostPerWeek(), 2),
                Targets::number($board->windsPerWeek($rules->windEvery), 2),
                Targets::percent($board->savedShare($rules->windEvery)),
            ], array_keys($boards), array_values($boards)),
            ['left', 'right', 'right', 'right', 'right', 'right', 'right', 'right'],
        ));
    }

    /**
     * The story pace in the careers that buy from Dutch: for each step, the day its set was found
     * against the day its level came, and how often and how long the step waited for its set. Then
     * the boss runs: the days each was tried, the days from its opening to its win, and the day
     * Columbus was freed.
     *
     * @param array<string, CareerResults> $results Keyed by play style.
     */
    private function storyPace(StoryRules $rules, int $patrolsPerDay, array $results): void
    {
        $briefings = [];
        $drops = 0;
        for ($number = 1; $number <= $rules->briefingCount(); $number++) {
            $briefings[] = sprintf('%d (%d supplies)', $rules->briefingLevel($number), $rules->drop($number));
            $drops += $rules->drop($number);
        }
        $paid = [];
        foreach ($results as $result) {
            $paid[] = sprintf('%s %s', $result->style->label(), Targets::number($result->story->drops ?? 0.0, 0));
        }
        $this->write($this->out, sprintf(
            "\nThe story path, in the careers above (decisions 47, 54 and 59). Invasion night is done before the first patrol. While a set of\n"
            . "story events is open, a patrol's event is a story event from it %d%% of the time. Once the player has the level the next step waits\n"
            . "on, every patrol is a story event until the set is found. The steps are Harlan's briefings at levels %s,\n"
            . "each opened as soon as it is due and its drop carried, then City Hall at level %d, once Bakalar is beaten and the last set found.\n"
            . "Set is the day the step's set was complete, Level the day its level came, on average. Waits is how often the level came first, and\n"
            . "Wait how long the step then waited for its set, in days, on average and at most. Days count from the start of day 1, and each of the\n"
            . "day's %d patrols takes an equal part of it. A career that reaches the top level before Columbus is freed plays on until it is, to\n"
            . "see the runs and City Hall's wait, and nothing else counts those days. Harlan's drops come to %d supplies, and the careers above count\n"
            . "them as earned. Paid a career, on average: %s.\n\n",
            $rules->sharePercent,
            implode(', ', $briefings),
            $rules->cityHallLevel,
            $patrolsPerDay,
            $drops,
            implode(', ', $paid),
        ));

        $rows = [];
        foreach ($results as $result) {
            $story = $result->story;
            if (!$story instanceof StoryResults) {
                continue;
            }
            foreach ($story->levels as $step => $level) {
                $rows[] = [
                    $result->style->label(),
                    sprintf('%s, level %d', $step <= $rules->briefingCount() ? 'Briefing ' . $step : 'City Hall', $level),
                    ($story->setsDone[$step] ?? 0) === $story->careers ? Targets::number($story->setDay[$step] ?? INF, 1) : 'not all',
                    ($story->gatesReached[$step] ?? 0) === $story->careers ? Targets::number($story->gateDay[$step] ?? INF, 1) : 'not all',
                    Targets::percent($story->waitShare[$step] ?? 0.0),
                    sprintf('%s, %s', Targets::number($story->wait[$step] ?? 0.0, 2), Targets::number($story->longest[$step] ?? 0.0, 2)),
                ];
            }
        }
        $this->write($this->out, self::table(
            ['Player', 'Step', 'Set', 'Level', 'Waits', 'Wait: average, most'],
            $rows,
            ['left', 'left', 'right', 'right', 'right', 'right'],
        ));

        $this->write($this->out, sprintf(
            "\nThe boss runs, in the same careers. Bakalar opens with the level %d briefing, and City Hall at level %d once Bakalar is beaten and\n"
            . "the last set found. Once a run is open, the careful player starts it at the start of each game day, at full health, before patrolling,\n"
            . "played as in Boss runs, at their level then. It uses the day's first patrol. A loss ends the day. A win pays, they wear the boss gear\n"
            . "where it beats what they wear, and the day goes on. They never use a second wind. Tried is the days a run was tried, the win's day\n"
            . "included, and Opening to win the days from the run opening to its win, each on average and at the %dth percentile. Won is the day\n"
            . "of the win, on average. Columbus is freed on the day of the City Hall win.\n\n",
            $rules->briefingLevel($rules->briefingCount()),
            $rules->cityHallLevel,
            RunPace::PERCENTILE,
        ));
        $rows = [];
        foreach ($results as $result) {
            foreach ($result->story->runs ?? [] as $pace) {
                $rows[] = [
                    $result->style->label(),
                    $pace->run,
                    $pace->allWon() ? sprintf('%s, %s', Targets::number($pace->tries, 2), Targets::number($pace->triesSlow, 0)) : 'not won by all',
                    $pace->allWon() ? sprintf('%s, %s', Targets::number($pace->days, 2), Targets::number($pace->daysSlow, 2)) : 'not won by all',
                    $pace->allWon() ? Targets::number($pace->day, 1) : 'not won by all',
                ];
            }
        }
        $this->write($this->out, self::table(
            ['Player', 'Run', 'Tried: average, slow', 'Opening to win: average, slow', 'Won'],
            $rows,
            ['left', 'left', 'right', 'right', 'right'],
        ));
    }

    /**
     * What a drop and each kit grade do, at a few levels: the careful player in Dutch's weapon and
     * armor for the level and the best kit for it, then with one change. No target checks it.
     *
     * @return list<TargetCheck>
     */
    private function gear(Balance $balance, Catalog $catalog, int $seed, int $days): array
    {
        $armory = Armory::fromBalance($balance, $catalog);
        $rules = $armory->rules();
        $run = static fn (PlayStyle $style, int $level, Loadout $loadout): DayResults => DaySimulator::fromBalance($balance, $catalog, RandomDice::seeded($seed))
            ->run($style, $days, Sittings::One, $level, null, $loadout);

        $this->write($this->out, sprintf(
            "\n## Gear\n\n%s days per player at each level, in one sitting, played as in Days. The first row is the careful player every other table\n"
            . "plays: Dutch's weapon and armor for the level and the best kit for it. Each row below changes one thing: a drop in place of Dutch's piece\n"
            . "(every side's drops add the same), or another kit grade the level can wear, or none, in place of the best kit. Change is days lost against\n"
            . "the first row, in points. They play by their fight plan, as in Days: they aim only with a scope, and take cover when it pays. The\n"
            . "insert adds to their Defense in every round.\n",
            Targets::number($days, 0),
        ));

        foreach (self::GEAR_LEVELS as $level) {
            $careful = CarefulGear::loadout($armory, $level);
            $best = CarefulGear::kit($armory, $level);
            $tier = $rules->tier($level);
            $dropWeapon = $armory->drop(Faction::Russia, Slot::Weapon, $tier);
            $dropArmor = $armory->drop(Faction::Russia, Slot::Armor, $tier);
            $loadouts = [
                sprintf("Dutch's tier %d, %s", $tier, self::kitName($best)) => $careful,
                sprintf('Drop weapon, %+d Attack', $dropWeapon->attack - ($careful->weapon->attack ?? 0)) => $careful->with($dropWeapon),
                sprintf('Drop armor, %+d Defense', $dropArmor->defense - ($careful->armor->defense ?? 0)) => $careful->with($dropArmor),
                'Drop weapon and armor' => $careful->with($dropWeapon)->with($dropArmor),
                'No kit' => $armory->dutchLoadout($level),
            ];
            foreach (KitKind::cases() as $kind) {
                foreach (range(1, $rules->grades($kind)) as $grade) {
                    $kit = $armory->kit($kind, $grade);
                    if ($kit->level <= $level && $kit->id !== $best?->id) {
                        $loadouts[self::kitLabel($kind, $grade, $rules->gradeBonus($kind, $grade))] = $careful->with($kit);
                    }
                }
            }

            $results = [];
            foreach ($loadouts as $label => $loadout) {
                foreach (PlayStyle::cases() as $style) {
                    $results[$label][$style->value] = $run($style, $level, $loadout);
                }
            }
            $base = $results[array_key_first($results)];
            $change = static function (DayResults $result) use ($base): string {
                $before = $base[$result->style->value] ?? throw new \LogicException('The first row plays every style.');

                return sprintf('%+.1f', 100 * ($result->lossRate() - $before->lossRate()));
            };

            $this->write($this->out, sprintf("\n### Level %d\n\n", $level));
            $this->write($this->out, self::table(
                ['Gear', 'Days lost: Q, P, H', 'Change: Q, P, H', 'XP a day: Q, P, H'],
                array_map(static fn (string $label): array => [
                    $label,
                    self::styles($results[$label], static fn (DayResults $result): string => Targets::percent($result->lossRate())),
                    self::styles($results[$label], $change),
                    self::styles($results[$label], static fn (DayResults $result): string => Targets::number($result->perDay($result->xp), 0)),
                ], array_keys($results)),
                ['left', 'right', 'right', 'right'],
            ));
        }

        return [];
    }

    /**
     * A kit item's kind and grade, like "Scope 2", or "no kit".
     */
    private static function kitName(?GearItem $kit): string
    {
        return $kit === null || $kit->kit === null ? 'no kit' : sprintf('%s %d', $kit->kit->label(), $kit->grade ?? 0);
    }

    /**
     * A kit grade in a few words, like "Scope 2: aimed shot +75% damage".
     */
    private static function kitLabel(KitKind $kind, int $grade, int $bonus): string
    {
        return sprintf('%s %d: %s', $kind->label(), $grade, match ($kind) {
            KitKind::Scope => sprintf('aimed shot +%d%% damage', $bonus),
            KitKind::TraumaKit => sprintf('Bandage +%d%% of full health', $bonus),
            KitKind::Insert => sprintf('+%d Defense', $bonus),
            KitKind::Radio => sprintf('+%d%% events', $bonus),
        });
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
            "\n## Backgrounds\n\n%s days per player at each of levels %s, added up, played as in Every level. The mechanic's edge is with Dutch,\nwhom the day simulator never visits, so the mechanic's row is the game with no bonus: Careers shows the mechanic's trades. Moved first is\nfights the cop moved first in, a day.\n\n",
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
     * The level table: the XP to reach each level, the careful player's numbers there, and each
     * enemy role's numbers against them. Then the gear and Dutch's prices: each tier and kit grade.
     */
    private function levelTable(Balance $balance, Catalog $catalog): void
    {
        $players = PlayerRules::fromBalance($balance);
        $combat = CombatRules::fromBalance($balance);
        $armory = Armory::fromBalance($balance, $catalog);
        $gear = $armory->rules();
        $shop = ShopRules::fromBalance($balance, $gear);
        $levels = $players->levels();

        $this->write($this->out, sprintf(
            "\n## Levels\n\nThe XP to reach each level, and the careful player's numbers there, in Dutch's weapon and armor for it and the best kit. A level\nadds %d health, %d Attack and %d Defense. Each role's enemies are shown as health, Attack and Defense against a player of that level.\n\n",
            $levels->step->health,
            $levels->step->attack,
            $levels->step->defense,
        ));
        $this->write($this->out, self::table(
            ['Level', 'XP', 'Health', 'Attack', 'Defense', 'Tier', 'Kit', ...array_map(static fn (Role $role): string => $role->label(), Role::cases())],
            array_map(static function (int $level) use ($players, $combat, $levels, $armory): array {
                $stats = $players->stats($level, null, CarefulGear::loadout($armory, $level));

                return [
                    (string) $level,
                    Targets::number($levels->mark($level), 0),
                    (string) $stats->maxHealth,
                    (string) $stats->attack,
                    (string) $stats->defense,
                    (string) ($stats->loadout->weapon->tier ?? 0),
                    self::kitName($stats->loadout->kit),
                    ...array_map(static function (Role $role) use ($combat, $level): string {
                        $enemy = $combat->enemy($role, $level);

                        return sprintf('%d, %d, %d', $enemy->health, $enemy->attack, $enemy->defense);
                    }, Role::cases()),
                ];
            }, range(1, $levels->maxLevel)),
            ['right', 'right', 'right', 'right', 'right', 'right', 'left', ...array_map(static fn (Role $role): string => 'right', Role::cases())],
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
        $this->write($this->out, sprintf(
            "\nThe gear and Dutch's prices, in supplies: what Dutch's weapon adds to Attack and his armor to Defense, at each tier, and a drop at the tier,\n"
            . "which adds %d more. Each item needs its tier's level. The captured piece is a drop on Dutch's shelf, at %d times his price for its slot.\n"
            . "Dutch pays %d%% of his price for anything he buys, a drop included. The mechanic pays %d%% less and gets %d%% more.\n\n",
            $gear->dropBonus,
            $shop->capturedTimes,
            $shop->sellPercent,
            $players->bonuses()->tradePercent(Background::Mechanic),
            $players->bonuses()->tradePercent(Background::Mechanic),
        ));
        $this->write($this->out, self::table(
            ['Tier', 'Level', "Dutch's weapon", "Dutch's armor", 'Price: weapon, armor', 'Drop weapon', 'Drop armor', 'Captured: weapon, armor', 'Dutch pays: weapon, armor'],
            array_map(static function (int $tier) use ($armory, $gear, $shop): array {
                $weapon = $armory->dutch(Slot::Weapon, $tier);
                $armor = $armory->dutch(Slot::Armor, $tier);
                $dropWeapon = $armory->drop(Faction::Russia, Slot::Weapon, $tier);
                $dropArmor = $armory->drop(Faction::Russia, Slot::Armor, $tier);

                return [
                    (string) $tier,
                    (string) $gear->tierLevel($tier),
                    sprintf('%+d Attack', $weapon->attack),
                    sprintf('%+d Defense', $armor->defense),
                    sprintf('%s, %s', Targets::number($shop->buyPrice($weapon, 0), 0), Targets::number($shop->buyPrice($armor, 0), 0)),
                    sprintf('%+d Attack', $dropWeapon->attack),
                    sprintf('%+d Defense', $dropArmor->defense),
                    sprintf('%s, %s', Targets::number($shop->buyPrice($dropWeapon, 0), 0), Targets::number($shop->buyPrice($dropArmor, 0), 0)),
                    sprintf('%s, %s', Targets::number($shop->sellPrice($weapon, 0), 0), Targets::number($shop->sellPrice($armor, 0), 0)),
                ];
            }, range(1, $gear->tiers())),
            ['right', 'right', 'right', 'right', 'right', 'right', 'right', 'right', 'right'],
        ));
        $this->write($this->out, sprintf("\nKit: each grade, the level it needs, what it adds and Dutch's price. The pack holds %d items.\n\n", $gear->packSize));
        $rows = [];
        foreach (KitKind::cases() as $kind) {
            foreach (range(1, $gear->grades($kind)) as $grade) {
                $kit = $armory->kit($kind, $grade);
                $rows[] = [
                    $kind->label(),
                    (string) $grade,
                    (string) $gear->gradeLevel($kind, $grade),
                    self::kitLabel($kind, $grade, $gear->gradeBonus($kind, $grade)),
                    Targets::number($shop->buyPrice($kit, 0), 0),
                    Targets::number($shop->sellPrice($kit, 0), 0),
                ];
            }
        }
        $this->write($this->out, self::table(['Kit', 'Grade', 'Level', 'Adds', 'Price', 'Dutch pays'], $rows, ['left', 'right', 'right', 'left', 'right', 'right']));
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
