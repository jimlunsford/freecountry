<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Game\PlayerStats;
use FreeCountry\Game\Story\PlayerStory;

/**
 * The day simulator's player as they play: their numbers, health, XP, supplies carried and stashed,
 * the drops they would have found, and in a career what they bought, sold and wore when, how their
 * story went and their board. It changes as they go.
 */
final class SimulatedPlayer
{
    public int $health;

    public int $xp = 0;

    public int $stashed = 0;

    /** The day being played, counted from 1. */
    public int $day = 0;

    /** @var array<int, float> Drops they would have found, keyed by tier: each win adds its drop chance. */
    public array $drops = [];

    /** @var array<int, int> The day they first wore each tier's weapon or better, keyed by tier. */
    public array $weaponDays = [];

    /** @var array<int, int> The day they first wore each tier's armor or better, keyed by tier. */
    public array $armorDays = [];

    /** @var array<int, int> The day they first wore each kit level's best kit or a newer one, keyed by level. */
    public array $kitDays = [];

    /** Supplies spent at Dutch's. */
    public int $spent = 0;

    /** Supplies Dutch paid them. */
    public int $sold = 0;

    /** Items bought at Dutch's. */
    public int $bought = 0;

    /** Drops they wore. */
    public int $dropsWorn = 0;

    /** Drops they sold. */
    public int $dropsSold = 0;

    /** True in a career where a win can drop gear for them to wear or sell. */
    public bool $findsDrops = false;

    /** Their story, in a career: invasion night is done before the first patrol. Null outside one. */
    public ?PlayerStory $story = null;

    /**
     * Days from the career's start at the patrol being played: day 1 runs from 0 to 1, and each
     * patrol of the day takes its share of it, so patrol 8 of 15 on day 3 starts at 2.47.
     */
    public float $clock = 0.0;

    /** @var array<int, float> When each level was reached, by the clock, keyed by level from 2. */
    public array $levelClocks = [];

    /** @var array<int, float> When each set of story events was complete, keyed by set from 1. */
    public array $setClocks = [];

    /** @var array<int, float> When each of Harlan's briefings was had, keyed by briefing from 1. */
    public array $briefingClocks = [];

    /** @var array<string, float> When each boss run opened, by the clock, keyed by run id. */
    public array $runOpened = [];

    /** @var array<string, float> When each boss run was won, by the clock, keyed by run id. */
    public array $runWon = [];

    /** @var array<string, int> The days each boss run was tried, keyed by run id. */
    public array $runTries = [];

    /** True once Columbus is freed: every patrol fight is a holdout (decisions 63 and 65). */
    public bool $freed = false;

    /** True when the day being played started with a boss run, won or lost. */
    public bool $runDay = false;

    /** Supplies Harlan's briefings paid. */
    public int $storyDrops = 0;

    /** The game day of the career's first day, which picks each day's board. Null outside a career. */
    public ?string $firstDay = null;

    /** @var list<string> The day's jobs on the safehouse board, by id. */
    public array $jobs = [];

    /** @var array<string, int> The day's progress on each job, by id. */
    public array $progress = [];

    /** @var array<string, true> The day's jobs done, by id. */
    public array $done = [];

    public function __construct(
        public PlayerStats $stats,
        public int $carried,
    ) {
        $this->health = $stats->maxHealth;
    }
}
