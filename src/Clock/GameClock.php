<?php

declare(strict_types=1);

namespace FreeCountry\Clock;

use FreeCountry\Balance\Balance;

/**
 * Game time. The game runs on Eastern time and the 24-hour clock everywhere.
 *
 * The time zone comes from the balance file (clock.timezone). Stored times are UTC;
 * this class converts them for display, as in "0400 EST".
 */
final class GameClock
{
    private readonly \DateTimeZone $zone;

    /**
     * @param (\Closure(): \DateTimeImmutable)|null $now Tests pass a fixed moment here.
     */
    public function __construct(string $timezone, private readonly ?\Closure $now = null)
    {
        $this->zone = new \DateTimeZone($timezone);
    }

    public static function fromBalance(Balance $balance): self
    {
        return new self($balance->string('clock.timezone'));
    }

    public function zone(): \DateTimeZone
    {
        return $this->zone;
    }

    public function now(): \DateTimeImmutable
    {
        $now = $this->now !== null ? ($this->now)() : new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $now->setTimezone($this->zone);
    }

    /**
     * 24-hour game time with no colon, like "0400" or "2215".
     */
    public function time(\DateTimeInterface $moment): string
    {
        return $this->inZone($moment)->format('Hi');
    }

    /**
     * The zone's short name at that moment: "EST" in winter, "EDT" in summer.
     */
    public function zoneLabel(\DateTimeInterface $moment): string
    {
        return $this->inZone($moment)->format('T');
    }

    private function inZone(\DateTimeInterface $moment): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($moment)->setTimezone($this->zone);
    }
}
