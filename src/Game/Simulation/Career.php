<?php

declare(strict_types=1);

namespace FreeCountry\Game\Simulation;

use FreeCountry\Account\Background;

/**
 * One simulated career: the day the player reached each level, counted from day 1, the drops they
 * would have found in each tier, what they did at Dutch's, how their story went, and their board.
 */
final class Career
{
    /**
     * @param array<int, int> $reached The day each level was reached, keyed by level. Level 1 is
     *     day 0, the start. A level not reached in time is left out.
     * @param int $days Days played.
     * @param int $xp XP earned over every day.
     * @param int $daysLost Days that ended in a lost fight.
     * @param array<int, float> $drops The drops the player would have found in each tier, keyed by
     *     tier: each win's drop chance, added up.
     * @param array<int, int> $weaponDays The day they first wore each tier's weapon or better,
     *     keyed by tier. Tier 1 is day 0, the starting gear. A tier not reached is left out.
     * @param array<int, int> $armorDays The same for armor.
     * @param array<int, int> $kitDays The day they first wore the best kit for each level it
     *     changes at, or a newer one, keyed by that level.
     * @param int $spent Supplies spent at Dutch's.
     * @param int $sold Supplies Dutch paid them, for drops and for what came off.
     * @param int $bought Items bought.
     * @param int $dropsWorn Drops worn.
     * @param int $dropsSold Drops sold.
     * @param int $kept Supplies earned, less what heals, bandages, events and losses took. Harlan's
     *     supply drops count as earned.
     * @param StoryPace|null $story The career's story path, when the simulator plays the story.
     * @param BoardPace|null $board The career's safehouse board, when the simulator plays it.
     */
    public function __construct(
        public readonly PlayStyle $style,
        public readonly ?Background $background,
        public readonly array $reached,
        public readonly int $days,
        public readonly int $xp,
        public readonly int $daysLost,
        public readonly array $drops = [],
        public readonly array $weaponDays = [],
        public readonly array $armorDays = [],
        public readonly array $kitDays = [],
        public readonly int $spent = 0,
        public readonly int $sold = 0,
        public readonly int $bought = 0,
        public readonly int $dropsWorn = 0,
        public readonly int $dropsSold = 0,
        public readonly int $kept = 0,
        public readonly ?StoryPace $story = null,
        public readonly ?BoardPace $board = null,
    ) {
    }

    /**
     * The same career, with its story path.
     */
    public function withStory(StoryPace $story): self
    {
        return $this->with($story, $this->board);
    }

    /**
     * The same career, with its board.
     */
    public function withBoard(BoardPace $board): self
    {
        return $this->with($this->story, $board);
    }

    private function with(?StoryPace $story, ?BoardPace $board): self
    {
        return new self(
            $this->style,
            $this->background,
            $this->reached,
            $this->days,
            $this->xp,
            $this->daysLost,
            $this->drops,
            $this->weaponDays,
            $this->armorDays,
            $this->kitDays,
            $this->spent,
            $this->sold,
            $this->bought,
            $this->dropsWorn,
            $this->dropsSold,
            $this->kept,
            $story,
            $board,
        );
    }
}
