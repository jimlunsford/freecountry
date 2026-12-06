<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

/**
 * Why the game turned down a patrol action. The screens say it in plain words.
 */
enum Refusal: string
{
    /** A fight is open. It must be finished first. */
    case FightOpen = 'fight-open';

    /** An event waits for a choice. */
    case EventOpen = 'event-open';

    /** A win's drop waits to be worn, packed or left. */
    case DropWaiting = 'drop-waiting';

    /** A boss run is on. It ends only in a win or a loss. */
    case RunOpen = 'run-open';

    /** A boss win's gear waits for room in the pack (decision 64). */
    case BossGearWaiting = 'boss-gear-waiting';

    /** Invasion night comes before the first patrol. */
    case NightFirst = 'night-first';

    /** Harlan's briefing is due: it must be opened before the next patrol. */
    case BriefingWaiting = 'briefing-waiting';

    /** Lost a fight: no patrols until the next daily reset. */
    case OutUntilReset = 'out-until-reset';

    case NoPatrolsLeft = 'no-patrols-left';

    case NoHealth = 'no-health';

    /** The form was for a patrol that already went out. */
    case PatrolStale = 'patrol-stale';

    /** The form was for a choice that was already made. */
    case ChoiceStale = 'choice-stale';

    /** The form was for a round that was already played. */
    case MoveStale = 'move-stale';

    /** The move can't be played now, like Bandage at full health. */
    case MoveNotAllowed = 'move-not-allowed';

    /** The form named a choice the event doesn't have. */
    case NotAChoice = 'not-a-choice';

    /**
     * What the player reads.
     *
     * @param string $reset The next daily reset, like "0400 EST".
     */
    public function message(string $reset): string
    {
        return match ($this) {
            self::FightOpen => 'Finish this fight first.',
            self::EventOpen => 'Make your choice first.',
            self::DropWaiting => 'Wear, pack or leave your drop first.',
            self::RunOpen => 'Your boss run is still on. It ends in a win or a loss.',
            self::BossGearWaiting => 'Wear or pack the boss gear first.',
            self::NightFirst => 'Invasion night comes first.',
            self::BriefingWaiting => 'Harlan wants to see you before you head out again.',
            self::OutUntilReset => sprintf('Out until %s. No patrols until the new day.', $reset),
            self::NoPatrolsLeft => sprintf('No patrols left today. More at %s.', $reset),
            self::NoHealth => 'No health left. Heal up before you head out.',
            self::PatrolStale => 'That patrol already went out. Here is where it stands.',
            self::ChoiceStale => 'That choice was already made. Here is where it stands.',
            self::MoveStale => 'That move was already played. Here is where the fight stands.',
            self::MoveNotAllowed => 'That move can\'t be played now.',
            self::NotAChoice => 'That isn\'t one of the choices.',
        };
    }

    /**
     * A short reason, for under a button that can't be used.
     */
    public function note(): string
    {
        return match ($this) {
            self::FightOpen => 'Fight in progress',
            self::EventOpen => 'Choice waiting',
            self::DropWaiting => 'Drop waiting',
            self::RunOpen => 'Run in progress',
            self::BossGearWaiting => 'Boss gear waiting',
            self::NightFirst => 'Invasion night first',
            self::BriefingWaiting => 'Harlan wants to see you',
            self::OutUntilReset => 'Out until the new day',
            self::NoPatrolsLeft => 'None left today',
            self::NoHealth => 'No health left',
            default => 'Not now',
        };
    }
}
