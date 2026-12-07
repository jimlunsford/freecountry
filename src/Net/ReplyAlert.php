<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * New replies under one of the player's posts (decision 78): the post, and how many replies came
 * since the player last saw them.
 */
final class ReplyAlert
{
    public function __construct(
        public readonly Post $post,
        public readonly int $count,
        public readonly int $newest,
    ) {
    }
}
