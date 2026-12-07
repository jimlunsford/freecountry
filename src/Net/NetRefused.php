<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * The net turned down a post, a reply or a reaction. Nothing changed.
 */
final class NetRefused extends \RuntimeException
{
    public function __construct(public readonly NetRefusal $refusal)
    {
        parent::__construct('Net action refused: ' . $refusal->value);
    }
}
