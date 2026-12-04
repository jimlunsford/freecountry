<?php

declare(strict_types=1);

namespace FreeCountry\Content;

/**
 * Turns a content line into what the player reads: picks one line from a list and fills in its
 * placeholders. docs/content-format.md lists the placeholders.
 */
final class Lines
{
    /**
     * Fill in a line's placeholders: {enemy} with the enemy's in-line name and the numbers with
     * their values. {enemy} is capitalized where a sentence starts: at the start of the line, or
     * after a full stop, question mark or exclamation mark. A placeholder without a value stays
     * as it is, which the content check stops before it reaches a player.
     *
     * @param array<string, string|int> $values Keyed by placeholder name, without braces.
     */
    public static function fill(string $line, array $values): string
    {
        return (string) preg_replace_callback(
            '/\{([a-z]+)\}/',
            static function (array $match) use ($line, $values): string {
                [$whole, $offset] = $match[0];
                $name = $match[1][0];
                if (!array_key_exists($name, $values)) {
                    return $whole;
                }

                $value = (string) $values[$name];
                if ($name === 'enemy' && self::startsASentence(substr($line, 0, $offset))) {
                    return mb_strtoupper(mb_substr($value, 0, 1)) . mb_substr($value, 1);
                }

                return $value;
            },
            $line,
            flags: PREG_OFFSET_CAPTURE,
        );
    }

    /**
     * One line of a list, picked by a stored number and a salt, so the same fight always shows
     * the same line. Each line is as likely as the next.
     *
     * @param non-empty-list<string> $lines
     */
    public static function pick(array $lines, int $seed, string $salt): string
    {
        $hash = hash('sha256', $seed . ':' . $salt);

        return $lines[hexdec(substr($hash, 0, 12)) % count($lines)];
    }

    /**
     * True when the text before a placeholder ends where a sentence starts.
     */
    private static function startsASentence(string $before): bool
    {
        return preg_match('/(?:\A|[.!?]["\x{201D}\x{2019})]*\s+)["\x{201C}\x{2018}(]*\z/u', $before) === 1;
    }
}
