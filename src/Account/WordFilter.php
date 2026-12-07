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
 *
 * A name is matched whole, with every space taken out (matches()). A post or reply on the radio
 * net is matched a word at a time (matchesPost(), decision 87).
 */
final class WordFilter
{
    private const SWAPS = [
        '0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '8' => 'b',
        '@' => 'a', '$' => 's', '!' => 'i', '|' => 'l',
    ];

    /**
     * Three or more single letters or digits in a row, each split from the next by spaces or
     * separators: "c a t", "c.a.t" or "c - a - t".
     */
    private const SPELLED_OUT = '/(?<![\p{L}\p{N}])[\p{L}\p{N}](?:[^\p{L}\p{N}]+[\p{L}\p{N}](?![\p{L}\p{N}])){2,}/u';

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

    /**
     * A name, matched whole: the spaces come out with the other separators.
     */
    public function matches(string $text): bool
    {
        $lower = self::lower($text);

        return $this->holdsTerm($lower) || $this->holdsWholeWord($lower);
    }

    /**
     * A post or reply on the radio net (decision 87). Taking the spaces out of a whole post would
     * let a short term show up across two ordinary words, so a space between two words is a break:
     * each word is checked for the "contains" terms on its own, with the separators inside it taken
     * out and the number swaps undone, as for a name. A run of three or more single letters split by
     * spaces or separators joins into one word first, so letters spaced out one at a time are still
     * caught. A term with a space in it matches the post's words in a row, each checked the same
     * way. "whole_word" terms match as they do for a name.
     */
    public function matchesPost(string $text): bool
    {
        $lower = self::lower($text);

        foreach (self::words($lower) as $word) {
            if ($this->holdsTerm($word)) {
                return true;
            }
        }

        return $this->holdsPhrase($lower) || $this->holdsWholeWord($lower);
    }

    /**
     * Whether the text holds a "contains" term: as written, with the separators taken out, or with
     * the number swaps undone too.
     */
    private function holdsTerm(string $lower): bool
    {
        $squashed = self::squash($lower);
        $swapped = self::squash(strtr($lower, self::SWAPS));

        foreach ($this->contains as $term) {
            $squashedTerm = self::squash($term);
            if (str_contains($lower, $term)
                || ($squashedTerm !== '' && (str_contains($squashed, $squashedTerm) || str_contains($swapped, $squashedTerm)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a post holds a "contains" term with a space in it: the term's words in a row, each
     * with its separators taken out, as written or with the number swaps undone.
     */
    private function holdsPhrase(string $lower): bool
    {
        $forms = null;
        foreach ($this->contains as $term) {
            $phrase = self::phrase($term);
            if (!str_contains($phrase, ' ')) {
                continue;
            }
            $forms ??= [self::phrase($lower), self::phrase(strtr($lower, self::SWAPS))];
            if (str_contains($forms[0], $phrase) || str_contains($forms[1], $phrase)) {
                return true;
            }
        }

        return false;
    }

    private function holdsWholeWord(string $lower): bool
    {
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

    /**
     * The words of a post (decision 87): each stretch between spaces, and each run of three or more
     * single letters, joined. A run is found before and after the number swaps, so "c 4 t" and
     * "c @ t" join too.
     *
     * @return list<string>
     */
    private static function words(string $lower): array
    {
        $words = self::split($lower);

        foreach ([$lower, strtr($lower, self::SWAPS)] as $form) {
            if (preg_match_all(self::SPELLED_OUT, $form, $runs) > 0) {
                foreach ($runs[0] as $run) {
                    $words[] = self::squash($run);
                }
            }
        }

        return $words;
    }

    /**
     * The words in a row, each with its separators taken out, joined by single spaces.
     */
    private static function phrase(string $text): string
    {
        $words = array_filter(array_map(self::squash(...), self::split($text)), static fn (string $word): bool => $word !== '');

        return implode(' ', $words);
    }

    /**
     * The stretches between spaces and line breaks.
     *
     * @return list<string>
     */
    private static function split(string $text): array
    {
        $words = preg_split('/[\s\p{Z}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? [] : $words;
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
