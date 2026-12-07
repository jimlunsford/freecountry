<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * One page of posts, newest first, and where the next page starts.
 */
final class PostPage
{
    /**
     * @param list<Post> $posts
     * @param int|null $older The id to page from for older posts, or null on the last page.
     */
    public function __construct(
        public readonly array $posts,
        public readonly ?int $older,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->posts === [];
    }
}
