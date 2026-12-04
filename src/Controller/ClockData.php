<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Clock\GameClock;

/**
 * The clock values a game screen shows: the status strip's countdown to 0400 and the feed's time.
 */
final class ClockData
{
    /**
     * @return array{resetTime: string, resetZone: string, secondsLeft: int, feedTime: string, feedZone: string}
     */
    public static function for(GameClock $clock, \DateTimeImmutable $now): array
    {
        $nextReset = $clock->nextReset($now);

        return [
            'resetTime' => $clock->dailyReset(),
            'resetZone' => $clock->zoneLabel($nextReset),
            'secondsLeft' => $nextReset->getTimestamp() - $now->getTimestamp(),
            'feedTime' => $clock->time($now),
            'feedZone' => $clock->zoneLabel($now),
        ];
    }

    /**
     * The next daily reset in words, like "0400 EST", for messages.
     */
    public static function reset(GameClock $clock, \DateTimeImmutable $now): string
    {
        return $clock->dailyReset() . ' ' . $clock->zoneLabel($clock->nextReset($now));
    }
}
