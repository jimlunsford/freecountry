<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

/**
 * Why the game turned down a boss run action: starting one, Next, a move, or the boss gear. Nothing
 * changed. The screens say it in plain words.
 */
enum RunRefusal: string
{
    /** The form was for a step, a round or a run that is already behind the player. */
    case RunStale = 'run-stale';

    /** Invasion night comes first. */
    case NightFirst = 'night-first';

    /** The run isn't open to the player: it waits on something, or another one comes first. */
    case NotOpen = 'not-open';

    /** The player beat this boss already. A beaten boss can't be fought again. */
    case Beaten = 'beaten';

    /** A run is open. It ends only in a win or a loss. */
    case RunOpen = 'run-open';

    /** A win's boss gear waits for room in the pack. */
    case GearWaiting = 'gear-waiting';

    /** A fight on patrol is open. */
    case FightOpen = 'fight-open';

    /** An event on patrol waits for a choice. */
    case EventOpen = 'event-open';

    /** A win's drop waits to be worn, packed or left. */
    case DropWaiting = 'drop-waiting';

    /** Harlan's briefing is due. */
    case BriefingWaiting = 'briefing-waiting';

    /** Lost a fight: nothing until the next daily reset. */
    case OutUntilReset = 'out-until-reset';

    /** A run uses one of the day's patrols. */
    case NoPatrolsLeft = 'no-patrols-left';

    case NoHealth = 'no-health';

    /**
     * The move can't be played now, like Fall back in a run, Fight it out against a boss or Bandage
     * at full health.
     */
    case MoveNotAllowed = 'move-not-allowed';

    /** The pack is full: the boss gear needs room, and wearing it puts what was worn in the pack. */
    case PackFull = 'pack-full';

    /** The boss gear is above the player's level. */
    case AboveLevel = 'above-level';

    /**
     * What the player reads.
     *
     * @param string $reset The next daily reset, like "0400 EST".
     */
    public function message(string $reset): string
    {
        return match ($this) {
            self::RunStale => 'That was already done. Here is where the run stands.',
            self::NightFirst => 'Invasion night comes first.',
            self::NotOpen => 'That run isn\'t open to you yet.',
            self::Beaten => 'You already beat that one.',
            self::RunOpen => 'Your run is still on. It ends in a win or a loss.',
            self::GearWaiting => 'Wear or pack the boss gear first.',
            self::FightOpen => 'Finish your fight first.',
            self::EventOpen => 'Make your choice on patrol first.',
            self::DropWaiting => 'Wear, pack or leave your drop first.',
            self::BriefingWaiting => 'Harlan wants to see you first.',
            self::OutUntilReset => sprintf('Out until %s. No boss runs until the new day.', $reset),
            self::NoPatrolsLeft => sprintf('A run takes a patrol, and none are left today. More at %s.', $reset),
            self::NoHealth => 'No health left. Heal up before you go.',
            self::MoveNotAllowed => 'That move can\'t be played now.',
            self::PackFull => 'Your pack is full. Leave something to make room.',
            self::AboveLevel => 'That is above your level.',
        };
    }

    /**
     * A short reason, for under a button that can't be used.
     */
    public function note(): string
    {
        return match ($this) {
            self::NightFirst => 'Invasion night first',
            self::NotOpen => 'Not open yet',
            self::Beaten => 'Beaten',
            self::RunOpen => 'Run in progress',
            self::GearWaiting => 'Boss gear waiting',
            self::FightOpen => 'Fight in progress',
            self::EventOpen => 'Choice waiting',
            self::DropWaiting => 'Drop waiting',
            self::BriefingWaiting => 'Harlan wants to see you',
            self::OutUntilReset => 'Out until the new day',
            self::NoPatrolsLeft => 'No patrols left today',
            self::NoHealth => 'No health left',
            self::PackFull => 'Pack is full',
            self::AboveLevel => 'Above your level',
            default => 'Not now',
        };
    }
}
