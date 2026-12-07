<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * A post or a reply as one player sees it: who sent it, when, its words or the event it tells of,
 * where it stands, its reactions and, for a post, how many replies it has.
 *
 * A player's post holds their words in $body. An event post holds none: the game posted it, and its
 * words come from the content when it shows, from the list its kind names, picked by $pick and filled
 * with the player's name and $level (see View\NetText).
 */
final class Post
{
    /**
     * @param array<string, int> $reactions How many players gave each reaction, by reaction id. A
     *     reaction no one gave is left out.
     * @param string|null $mine The reaction the player looking gave, or null.
     */
    public function __construct(
        public readonly int $id,
        public readonly ?int $playerId,
        public readonly ?string $playerName,
        public readonly ?int $parentId,
        public readonly ?string $event,
        public readonly ?int $pick,
        public readonly ?int $level,
        public readonly string $body,
        public readonly PostStatus $status,
        public readonly \DateTimeImmutable $createdAt,
        public readonly array $reactions = [],
        public readonly ?string $mine = null,
        public readonly int $replies = 0,
    ) {
    }

    public function isReply(): bool
    {
        return $this->parentId !== null;
    }

    /**
     * True for a post the game made for its player: a level-up or a win (section 8).
     */
    public function isEvent(): bool
    {
        return $this->event !== null;
    }

    public function isLive(): bool
    {
        return $this->status === PostStatus::Live;
    }

    /**
     * True when this player sent it. A post whose player deleted their account has no player.
     */
    public function isBy(int $playerId): bool
    {
        return $this->playerId === $playerId;
    }

    /**
     * How many players gave this reaction.
     */
    public function count(string $reaction): int
    {
        return $this->reactions[$reaction] ?? 0;
    }

    /**
     * The same post with its reactions and replies counted, as the player looking sees them.
     *
     * @param array<string, int> $reactions
     */
    public function withCounts(array $reactions, ?string $mine, int $replies): self
    {
        return new self(
            $this->id,
            $this->playerId,
            $this->playerName,
            $this->parentId,
            $this->event,
            $this->pick,
            $this->level,
            $this->body,
            $this->status,
            $this->createdAt,
            $reactions,
            $mine,
            $replies,
        );
    }
}
