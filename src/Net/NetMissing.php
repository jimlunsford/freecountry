<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * A net form named something that isn't there for the player: a post or player that doesn't exist,
 * a reply's reply, another player's post to delete, a reaction the net doesn't have, or a follow of
 * themselves. The screens never offer these, so the answer is the plain not-found page.
 */
final class NetMissing extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Net form named something that is not there.');
    }
}
