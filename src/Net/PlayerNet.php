<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * A player's own row on the net, in player_net: the newest reply under their posts they have seen,
 * whether the game makes event posts for them, and when their limits were last cleared by the
 * dev tools. A player with no row has seen nothing, has event posts on and has never had their
 * limits cleared.
 */
final class PlayerNet
{
    public function __construct(
        public readonly int $playerId,
        public readonly int $seenReplyId,
        public readonly bool $eventPosts,
        public readonly ?\DateTimeImmutable $limitsFrom,
    ) {
    }

    public static function fresh(int $playerId): self
    {
        return new self($playerId, 0, true, null);
    }
}
