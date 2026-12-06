<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Dice;

/**
 * The career simulator. A careful player plays day after day from level 1, each day as the day
 * simulator plays it, in one sitting. Their XP and levels grow as they go: a win that crosses a
 * mark levels them up on the spot, and the enemies grow with them. They buy their gear from Dutch,
 * wear the drops that beat it and sell the rest, and play the story path, its boss runs and the
 * safehouse board (DaySimulator::career()). It reports the day they reach each level, the drops they
 * would find in each tier, how soon after each tier's level they wear its weapon and armor, and
 * after each kit level its kit, the story pace, the runs and the board, on average over many
 * careers.
 */
final class CareerSimulator
{
    /** A career stops after this many days, reached the top level or not. */
    public const MAX_DAYS = 365;

    public function __construct(private readonly DaySimulator $days)
    {
    }

    /**
     * Built from the balance file, rolling every die with $dice.
     */
    public static function fromBalance(Balance $balance, Catalog $catalog, Dice $dice): self
    {
        return new self(DaySimulator::fromBalance($balance, $catalog, $dice));
    }

    /**
     * Play $careers careers in this style, one after another, with a background (null for none).
     * With $drops, wins drop gear as in the game. Without, the player buys all their gear from
     * Dutch: the careful player the targets assume (decision 44).
     */
    public function run(PlayStyle $style, int $careers, ?Background $background = null, int $maxDays = self::MAX_DAYS, bool $drops = true): CareerResults
    {
        if ($careers < 1) {
            throw new \InvalidArgumentException('Play at least one career.');
        }

        // Each career starts a game day after the one before, so the careers meet the board's runs at
        // every point.
        $list = [$this->days->career($style, $maxDays, $background, Sittings::One, $drops, DaySimulator::FIRST_DAY)];
        for ($career = 1; $career < $careers; $career++) {
            $list[] = $this->days->career($style, $maxDays, $background, Sittings::One, $drops, GameClock::addDays(DaySimulator::FIRST_DAY, $career));
        }

        $gear = $this->days->armory()->rules();
        $tierLevels = [];
        foreach (range(1, $gear->tiers()) as $tier) {
            $tierLevels[$tier] = $gear->tierLevel($tier);
        }

        $story = $this->days->story();
        $storyLevels = [];
        $runs = [];
        if ($story !== null) {
            foreach (range(1, count($story->book()->sets)) as $step) {
                $storyLevels[$step] = $story->gateLevel($step);
            }
            if ($this->days->runs() !== null) {
                $runs = array_keys($story->book()->runs);
            }
        }

        return CareerResults::from(
            $style,
            $background,
            $list,
            $this->days->players()->levels()->maxLevel,
            $tierLevels,
            CarefulGear::kitLevels($this->days->armory()),
            $storyLevels,
            $runs,
        );
    }
}
