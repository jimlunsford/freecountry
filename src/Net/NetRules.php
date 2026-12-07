<?php

declare(strict_types=1);

namespace FreeCountry\Net;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Story\PlayerStory;
use FreeCountry\Support\SettingsException;

/**
 * The radio net's numbers, from the net section of config/balance.php (decision 73), and who may send.
 */
final class NetRules
{
    /** The most any of the numbers may be. */
    private const MOST = 100000;

    public function __construct(
        public readonly int $maxLength,
        public readonly int $waitSeconds,
        public readonly int $perDay,
        public readonly int $pageSize,
    ) {
        $problems = [];
        self::check($problems, 'net.max_length', $maxLength, 1, self::MOST);
        self::check($problems, 'net.wait_seconds', $waitSeconds, 0, self::MOST);
        self::check($problems, 'net.per_day', $perDay, 1, self::MOST);
        self::check($problems, 'net.page_size', $pageSize, 1, 100);

        if ($problems !== []) {
            throw new SettingsException("The net's numbers in the balance file don't work:\n" . implode("\n", $problems));
        }
    }

    public static function fromBalance(Balance $balance): self
    {
        return new self(
            $balance->int('net.max_length'),
            $balance->int('net.wait_seconds'),
            $balance->int('net.per_day'),
            $balance->int('net.page_size'),
        );
    }

    /**
     * Posting and replying open once the player has had the first briefing, which comes at
     * level 2 (decision 74). Reading, reactions and follows are open from the start.
     */
    public function opensFor(PlayerStory $story): bool
    {
        return $story->briefingsHad >= 1;
    }

    /**
     * @param list<string> $problems
     */
    private static function check(array &$problems, string $key, int $value, int $min, int $max): void
    {
        if ($value < $min || $value > $max) {
            $problems[] = sprintf('%s is %d. It must be %d to %d.', $key, $value, $min, $max);
        }
    }
}
