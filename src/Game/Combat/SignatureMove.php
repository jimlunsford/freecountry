<?php

declare(strict_types=1);

namespace FreeCountry\Game\Combat;

/**
 * A boss's signature move, by the id config/story.php gives it. Its numbers are in the signatures
 * section of config/balance.php, and its lines in the boss's own dialogue file.
 */
enum SignatureMove: string
{
    /**
     * The boss warns one turn ahead, then strikes on its next turn with a hit that can't miss and
     * does big damage. Take cover on that round blocks most of it.
     */
    case WarnedStrike = 'warned-strike';

    /**
     * Once a fight, the first time the boss drops under a share of its health, it calls a guard
     * who fires for a few rounds and leaves. The guard can't be targeted.
     */
    case ExtraGuard = 'extra-guard';

    /**
     * The line lists the move's lines come from, in the boss's dialogue file.
     *
     * @return list<LogLine>
     */
    public function lines(): array
    {
        return match ($this) {
            self::WarnedStrike => [LogLine::Warning, LogLine::StrikeOpen, LogLine::StrikeCover],
            self::ExtraGuard => [LogLine::GuardCall, LogLine::GuardFires, LogLine::GuardLeaves],
        };
    }
}
