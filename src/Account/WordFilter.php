<?php

declare(strict_types=1);

namespace FreeCountry\Account;

/**
 * Matches text against a word list in the content filter format (docs/content-format.md).
 *
 * "contains" terms match anywhere, even inside a longer word. They also match with the spaces,
 * dots and other separators taken out, and with common number swaps undone (0 for o, 3 for e),
 * so "s.a.m.p.l.e" or "s4mple" can't slip past. "whole_word" terms match only as a whole word,
 * where only letters join a word: "Admin1" holds the word "admin", "Badminton" does not.
 * Matching ignores capitals.
 */
final class WordFilter
{
    private const SWAPS = [
        '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '8' => 'b',
        '@' => 'a', '$' => 's', '!' => 'i', '|' => 'l',
    ];

    /** @var list<string> */
    private readonly array $contains;

    /** @var list<string> */
    private readonly array $wholeWords;

    /**
     * @param array{contains: list<string>, whole_word: list<string>} $filter From ContentLoader::filter().
     */
    public function __construct(array $filter)
    {
        $this->contains = array_values(array_filter(array_map(self::lower(...), $filter['contains']), static fn (string $term): bool => $term !== ''));
        $this->wholeWords = array_values(array_filter(array_map(self::lower(...), $filter['whole_word']), static fn (string $term): bool => $term !== ''));
    }

    public function matches(string $text): bool
    {
        $lower = self::lower($text);
        $squashed = self::squash($lower);
        $swapped = self::squash(strtr($lower, self::SWAPS));

        foreach ($this->contains as $term) {
            $squashedTerm = self::squash($term);
            if (str_contains($lower, $term)
                || ($squashedTerm !== '' && (str_contains($squashed, $squashedTerm) || str_contains($swapped, $squashedTerm)))) {
                return true;
            }
        }

        $swappedWords = strtr($lower, self::SWAPS);
        foreach ($this->wholeWords as $term) {
            // Only letters join a word, so "Admin1" holds the word "admin" but "Badminton" doesn't.
            $pattern = '/(?<!\p{L})' . preg_quote($term, '/') . '(?!\p{L})/u';
            if (preg_match($pattern, $lower) === 1 || preg_match($pattern, $swappedWords) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function lower(string $text): string
    {
        return mb_strtolower(trim($text), 'UTF-8');
    }

    /**
     * Only the letters and digits, so separators can't hide a term.
     */
    private static function squash(string $text): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', $text);
    }
}
