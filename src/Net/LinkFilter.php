<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * The link filter (decision 79): the net carries no links, so a post or reply that holds anything
 * that reads as a web address doesn't go out. It reads as one when it holds:
 *
 * - a scheme: a word and "://", like "https://", or "http:", "https:", "ftp:" or "mailto:" on its
 *   own. "data:", "file:" and "javascript:" count only with "://" after them, since "Intel data: two
 *   trucks." and "On file: three names." are ordinary lines;
 * - "www." at the start of a word;
 * - a word, a dot and a top-level domain from config/net.php's list, with no letter or digit right
 *   after it: "example.com", "bit.ly/x", "news.example.co.uk", "name@example.org";
 * - four numbers joined by dots, an address like "192.0.2.7".
 *
 * Lookalike characters fold first, so a full-width dot or "．" reads as a dot, and the ideographic full
 * stop, which browsers take as a dot in an address, reads as one too. Capitals don't matter.
 *
 * Ordinary lines go out: a space after a full stop ends the word, and a single letter or a number
 * after a dot is no domain. "Columbus, Ind.", "St. Louis", "e.g.", "U.S.", "1.5 miles" and
 * "Mr. Smith said so." all go out. Domains that are everyday English words, like "it", "is", "me"
 * and "be", aren't on the list, so a missed space after a full stop doesn't read as a link.
 */
final class LinkFilter
{
    private const SCHEME = '/(?<![\p{L}\p{N}])(?:[a-z][a-z0-9+.-]*:\/\/|(?:https?|ftp|mailto):|www\.)/iu';

    private const ADDRESS = '/(?<![\d.])(?:\d{1,3}\.){3}\d{1,3}(?![\d.]*\d)/u';

    private readonly ?string $domainPattern;

    /**
     * @param list<string> $domains Top-level domains, lowercase, without the dot.
     */
    public function __construct(array $domains)
    {
        $this->domainPattern = $domains === []
            ? null
            : '/[\p{L}\p{N}][\p{L}\p{N}_-]*\.(?:' . implode('|', array_map(static fn (string $domain): string => preg_quote($domain, '/'), $domains)) . ')(?![\p{L}\p{N}])/iu';
    }

    public function matches(string $text): bool
    {
        $folded = \Normalizer::normalize($text, \Normalizer::FORM_KC);
        $folded = str_replace("\u{3002}", '.', is_string($folded) ? $folded : $text);

        return preg_match(self::SCHEME, $folded) === 1
            || preg_match(self::ADDRESS, $folded) === 1
            || ($this->domainPattern !== null && preg_match($this->domainPattern, $folded) === 1);
    }
}
