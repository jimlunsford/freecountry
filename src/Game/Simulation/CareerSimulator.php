<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Dice;

/**
 * The career simulator. A careful player plays day after day from level 1, each day as the day
 * simulator plays it, in one sitting. Their XP and levels grow as they go: a win that crosses a
 * mark levels them up on the spot, they wear Dutch's tier for their level, and the enemies grow
 * with them. It reports the day they reach each level, and the drops they would find in each
 * tier, on average over many careers.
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
     */
    public function run(PlayStyle $style, int $careers, ?Background $background = null, int $maxDays = self::MAX_DAYS): CareerResults
    {
        if ($careers < 1) {
            throw new \InvalidArgumentException('Play at least one career.');
        }

        $list = [$this->days->career($style, $maxDays, $background)];
        for ($career = 1; $career < $careers; $career++) {
            $list[] = $this->days->career($style, $maxDays, $background);
        }

        return CareerResults::from($style, $background, $list, $this->days->players()->levels()->maxLevel, $this->days->armory()->rules()->tiers());
    }
}
