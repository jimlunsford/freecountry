<?php

declare(strict_types=1);

namespace FreeCountry\Account;

/**
 * Thrown inside the sign-up transaction when the invite code was used or expired a moment ago.
 * It rolls the new account back.
 */
final class InviteGone extends \RuntimeException
{
}
