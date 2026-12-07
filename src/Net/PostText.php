<?php

declare(strict_types=1);

namespace FreeCountry\Net;

/**
 * What a player typed, made ready for the net: plain text only, with its line breaks kept (decision
 * 73 and section 4 of Phase 5, prompt 1). Nothing in it is formatted: no Markdown, no HTML. The
 * escaping happens when it shows: see View::postText().
 */
final class PostText
{
    /**
     * The most a post may hold in bytes, whatever its length in characters: a guard against text built
     * of marks stacked on one character. 280 characters of the longest emoji take about 7000 bytes.
     */
    public const MAX_BYTES = 8192;

    /** Control characters other than a line break and a tab. */
    private const CONTROLS = '/[\x{0000}-\x{0008}\x{000B}-\x{001F}\x{007F}-\x{009F}]/u';

    /**
     * Characters that flip the direction text shows in, so the words on screen could differ from
     * the words the filters read.
     */
    private const DIRECTION = '/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u';

    /** Spaces, and characters that show nothing, at either end. */
    private const ENDS = '/\A[\s\p{Z}\p{Cf}]+|[\s\p{Z}\p{Cf}]+\z/u';

    /**
     * The text as it goes out: valid UTF-8, every line break a "\n", no control characters but line
     * breaks and tabs, no characters that flip its direction, composed Unicode, and nothing blank at
     * either end. Lines inside keep their breaks.
     */
    public static function clean(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = (string) preg_replace([self::CONTROLS, self::DIRECTION], '', $text);
        $composed = \Normalizer::normalize($text, \Normalizer::FORM_C);
        $text = is_string($composed) ? $composed : $text;

        return (string) preg_replace(self::ENDS, '', $text);
    }

    /**
     * True when the text shows nothing: no letter, number, mark or sign.
     */
    public static function isBlank(string $text): bool
    {
        return preg_match('/[^\s\p{Z}\p{Cf}\p{Cc}]/u', $text) !== 1;
    }

    /**
     * The length the way a person counts it: one for each character they see, so a letter with its
     * accent or an emoji with its skin tone counts once.
     */
    public static function length(string $text): int
    {
        $length = grapheme_strlen($text);

        return is_int($length) ? $length : mb_strlen($text, 'UTF-8');
    }

    /**
     * True when the text runs past the net's length, in characters or in bytes.
     */
    public static function tooLong(string $text, int $maxLength): bool
    {
        return strlen($text) > self::MAX_BYTES || self::length($text) > $maxLength;
    }
}
