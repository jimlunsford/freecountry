<?php

declare(strict_types=1);

namespace FreeCountry\View;

/**
 * What one post or reply on the radio net shows, ready for templates/partials/net-post.php.
 *
 * A live post shows its player's name, linked to their page, when it went out, its words, the
 * reactions with their counts and, for a post, its replies. An event post is marked as from the
 * game. A deleted or removed post shows only its line, in its place. A hidden one shows its words to
 * its author, with its line under them.
 */
final class PostCard
{
    /**
     * @param list<array{id: string, label: string, count: int, mine: bool}> $reactions In order. None
     *     on a post that takes no reactions.
     * @param int|null $replies How many replies, for a post. Null for a reply.
     * @param string|null $delete The confirm page's address, on the player's own live post.
     * @param string $back The page the card is on, for its forms to come back to.
     */
    public function __construct(
        public readonly int $id,
        public readonly ?string $name,
        public readonly ?string $playerHref,
        public readonly string $when,
        public readonly string $datetime,
        public readonly bool $event,
        public readonly ?string $words,
        public readonly ?string $status,
        public readonly array $reactions,
        public readonly string $had,
        public readonly ?int $replies,
        public readonly ?string $delete,
        public readonly string $back,
    ) {
    }

    /**
     * The same card with only its words: no reactions, replies or Delete. For the delete confirm page.
     */
    public function preview(): self
    {
        return new self($this->id, $this->name, $this->playerHref, $this->when, $this->datetime, $this->event, $this->words, $this->status, [], '', null, null, $this->back);
    }

    /**
     * The card's id in the page, so a redirect lands on it.
     */
    public function anchor(): string
    {
        return self::anchorFor($this->id);
    }

    public static function anchorFor(int $id): string
    {
        return 'post-' . $id;
    }

    /**
     * The post's own page: its replies and its reply box.
     */
    public function href(): string
    {
        return NetPaths::post($this->id);
    }

    public function reactAction(): string
    {
        return NetPaths::post($this->id) . '/react';
    }
}
