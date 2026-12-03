<?php

declare(strict_types=1);

namespace FreeCountry\Account;

/**
 * Player names: the display name other players see. Players log in by email, never by name.
 *
 * The rules:
 * - 3 to 20 characters once the spaces at each end are trimmed.
 * - Letters, numbers, spaces and special characters are all allowed, with at least one letter
 *   or number, one space at a time and no more than two accent marks stacked on a letter.
 * - No invisible or control characters, and no space other than the plain one.
 * - Unique, regardless of capitals. Lookalike forms count as the same name too, so a
 *   full-width "Ｓａｍ" is taken when "Sam" is.
 * - Not on the slur filter list, and not a reserved name (staff words and the story's
 *   characters). Both lists live in the content folder.
 */
final class PlayerName
{
    /** Characters that print nothing, beyond the control and format characters. */
    private const INVISIBLE = '/[\x{034F}\x{115F}\x{1160}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{2800}\x{3164}\x{FE00}-\x{FE0F}\x{FFA0}\x{E0100}-\x{E01EF}]/u';

    /** The longest key the database holds. Only a name full of odd ligatures gets near it. */
    private const KEY_MAX = 80;

    public function __construct(
        private readonly WordFilter $slurs,
        private readonly WordFilter $reserved,
    ) {
    }

    /**
     * The name as it will be shown: ends trimmed, Unicode in its composed form.
     */
    public static function clean(string $name): string
    {
        if (preg_match('//u', $name) !== 1) {
            // Not valid UTF-8. Leave it for problem() to refuse.
            return trim($name);
        }

        $trimmed = (string) preg_replace('/\A[\s\p{Z}]+|[\s\p{Z}]+\z/u', '', $name);

        $composed = \Normalizer::normalize($trimmed, \Normalizer::FORM_C);

        return is_string($composed) ? $composed : $trimmed;
    }

    /**
     * The form names are compared in: lookalikes folded together, capitals ignored.
     */
    public static function key(string $name): string
    {
        $clean = self::clean($name);
        $folded = \Normalizer::normalize($clean, \Normalizer::FORM_KC);

        return mb_strtolower(is_string($folded) ? $folded : $clean, 'UTF-8');
    }

    /**
     * Why a name won't do, or null if it is fine. Uniqueness is checked against the database
     * separately, by Players::nameTaken().
     */
    public function problem(string $name): ?string
    {
        $name = self::clean($name);

        if ($name === '') {
            return 'Pick a name.';
        }

        if (preg_match('//u', $name) !== 1) {
            return 'That name has characters we can\'t read. Type it again.';
        }

        $length = mb_strlen($name, 'UTF-8');
        if ($length < Rules::NAME_MIN || $length > Rules::NAME_MAX) {
            return sprintf('Names are %d to %d characters long.', Rules::NAME_MIN, Rules::NAME_MAX);
        }

        if (preg_match('/[\p{C}]|[^\P{Z} ]/u', $name) === 1 || preg_match(self::INVISIBLE, $name) === 1) {
            return 'Names can\'t hold invisible characters. Use letters, numbers, spaces and symbols you can see.';
        }

        if (str_contains($name, '  ')) {
            return 'Use one space at a time.';
        }

        if (preg_match('/[\p{L}\p{N}]/u', $name) !== 1) {
            return 'Names need at least one letter or number.';
        }

        if (preg_match('/\p{M}{3,}/u', $name) === 1) {
            return 'That name stacks too many accent marks.';
        }

        $key = self::key($name);
        if (mb_strlen($key, 'UTF-8') > self::KEY_MAX) {
            return sprintf('Names are %d to %d characters long.', Rules::NAME_MIN, Rules::NAME_MAX);
        }

        if ($this->slurs->matches($key)) {
            return 'That name isn\'t allowed. Pick another.';
        }

        if ($this->reserved->matches($key)) {
            return 'That name is reserved. Pick another.';
        }

        return null;
    }
}
