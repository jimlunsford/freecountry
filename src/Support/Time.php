<?php

declare(strict_types=1);

namespace FreeCountry\Support;

/**
 * Times in and out of the database. The database stores UTC, as "2026-12-03 09:00:00".
 */
final class Time
{
    private const FORMAT = 'Y-m-d H:i:s';

    /**
     * A moment as a UTC database value.
     */
    public static function db(\DateTimeInterface $moment): string
    {
        return \DateTimeImmutable::createFromInterface($moment)
            ->setTimezone(new \DateTimeZone('UTC'))
            ->format(self::FORMAT);
    }

    /**
     * A UTC database value as a moment.
     */
    public static function fromDb(string $value): \DateTimeImmutable
    {
        $moment = \DateTimeImmutable::createFromFormat('!' . self::FORMAT, $value, new \DateTimeZone('UTC'));
        if ($moment === false) {
            throw new \UnexpectedValueException(sprintf('Not a database time: "%s".', $value));
        }

        return $moment;
    }

    /**
     * $moment moved by a number of seconds, forward or back.
     */
    public static function plus(\DateTimeInterface $moment, int $seconds): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($moment)->modify(sprintf('%+d seconds', $seconds));
    }
}
