<?php

declare(strict_types=1);

namespace FreeCountry\Http;

/**
 * The outcome of looking up a request in the router.
 */
enum MatchStatus
{
    case Found;
    case NotFound;
    case MethodNotAllowed;
}
