<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Net;

use FreeCountry\Net\PostText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PostTextTest extends TestCase
{
    public function testCleaningTrimsTheEndsAndKeepsTheLineBreaksInside(): void
    {
        self::assertSame("Contact at the depot.\n\nHolding.", PostText::clean("  \r\nContact at the depot.\r\n\r\nHolding.\t \n"));
        self::assertSame("One\nTwo", PostText::clean("One\rTwo"));
    }

    public function testCleaningTakesOutControlAndDirectionCharacters(): void
    {
        self::assertSame("ab\tc", PostText::clean("a\u{0007}b\tc\u{0000}"));
        self::assertSame('moc.elpmaxe', PostText::clean("\u{202E}moc.elpmaxe\u{202C}"));
        self::assertSame('x', PostText::clean("\u{200B}\u{FEFF}x\u{200B}"));
    }

    public function testCleaningComposesAndRepairsTheText(): void
    {
        self::assertSame("caf\u{00E9}", PostText::clean("cafe\u{0301}"));
        self::assertTrue(mb_check_encoding(PostText::clean("ok \xC3\x28"), 'UTF-8'));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function blanks(): iterable
    {
        yield 'empty' => ['', true];
        yield 'spaces and breaks' => ["  \n\t ", true];
        yield 'no-break and ideographic spaces' => ["\u{00A0}\u{3000}", true];
        yield 'zero-width characters' => ["\u{200B}\u{200D}\u{FEFF}", true];
        yield 'a word' => ['Word.', false];
        yield 'a number' => ['0', false];
        yield 'an emoji' => ["\u{1F4FB}", false];
    }

    #[DataProvider('blanks')]
    public function testABlankPostShowsNothing(string $text, bool $blank): void
    {
        self::assertSame($blank, PostText::isBlank($text));
    }

    public function testLengthCountsWhatAPersonSees(): void
    {
        self::assertSame(5, PostText::length('abcde'));
        // An accent on its letter, a family emoji and a thumbs up with its skin tone count one each.
        self::assertSame(3, PostText::length("e\u{0301}\u{1F468}\u{200D}\u{1F469}\u{200D}\u{1F467}\u{1F44D}\u{1F3FD}"));
    }

    public function testTooLongPastTheLengthOrTheBytes(): void
    {
        self::assertFalse(PostText::tooLong(str_repeat('a', 280), 280));
        self::assertTrue(PostText::tooLong(str_repeat('a', 281), 280));
        self::assertFalse(PostText::tooLong(str_repeat("\u{1F44D}", 280), 280));
        // One letter with a thousand marks stacked on it is one character, but too many bytes.
        self::assertTrue(PostText::tooLong('a' . str_repeat("\u{0301}", 5000), 280));
    }
}
