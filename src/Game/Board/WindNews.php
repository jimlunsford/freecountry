<?php

declare(strict_types=1);

namespace FreeCountry\Game\Board;

/**
 * What a full board or a boss win did about a second wind. Each has its line in the second wind's
 * dialogue file.
 */
enum WindNews: string
{
    /** A full-board day gave a second wind, as every tenth does: "earned_board". */
    case FromBoard = 'board';

    /** A boss win gave a second wind: "earned_boss". Phase 4, prompt 3 wins them. */
    case FromBoss = 'boss';

    /** One was due, but the player already held the most: "holding_two". The count goes on. */
    case HoldingTwo = 'holding-two';

    /**
     * The line list in the second wind's dialogue file.
     */
    public function lines(): string
    {
        return match ($this) {
            self::FromBoard => 'earned_board',
            self::FromBoss => 'earned_boss',
            self::HoldingTwo => 'holding_two',
        };
    }
}
