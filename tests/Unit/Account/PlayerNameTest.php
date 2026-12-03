<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Account;

use FreeCountry\Account\PlayerName;
use FreeCountry\Account\WordFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlayerNameTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function goodNames(): iterable
    {
        yield 'three letters' => ['Ash'];
        yield 'twenty characters' => ['Sergeant Pepperoni 7'];
        yield 'numbers' => ['1776'];
        yield 'spaces and symbols' => ['Rust & Bone #4'];
        yield 'accents' => ['José Martí'];
        yield 'other alphabets' => ['李小龙'];
        yield 'emoji' => ['Ash ☆ 🦅'];
        yield 'spaces at the ends are trimmed' => ['   Ash   '];
    }

    #[DataProvider('goodNames')]
    public function testAcceptsLettersNumbersSpacesAndSymbols(string $name): void
    {
        self::assertNull($this->names()->problem($name));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badNames(): iterable
    {
        yield 'empty' => ['', 'Pick a name.'];
        yield 'only spaces' => ['    ', 'Pick a name.'];
        yield 'too short' => ['Al', '3 to 20 characters'];
        yield 'too short after trimming' => ['  Al  ', '3 to 20 characters'];
        yield 'too long' => ['Sergeant Pepperoni 77', '3 to 20 characters'];
        yield 'zero-width space' => ["Ash\u{200B}ley", 'invisible'];
        yield 'right-to-left override' => ["Ash\u{202E}ley", 'invisible'];
        yield 'Hangul filler' => ["Ash\u{3164}ley", 'invisible'];
        yield 'braille blank' => ["Ash\u{2800}ley", 'invisible'];
        yield 'non-breaking space' => ["Ash\u{00A0}ley", 'invisible'];
        yield 'tab' => ["Ash\tley", 'invisible'];
        yield 'new line' => ["Ash\nley", 'invisible'];
        yield 'double space' => ['Ash  Ley', 'one space at a time'];
        yield 'no letter or number' => ['!!!', 'at least one letter or number'];
        yield 'stacked accent marks' => ["Ash\u{0301}\u{0301}\u{0301}", 'too many accent marks'];
        yield 'bad UTF-8' => ["Ash\xFFley", 'can\'t read'];
    }

    #[DataProvider('badNames')]
    public function testRefusesBadNames(string $name, string $expected): void
    {
        self::assertStringContainsString($expected, (string) $this->names()->problem($name));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function filteredNames(): iterable
    {
        yield 'contains term' => ['xxbadwordxx'];
        yield 'capitals' => ['BadWord'];
        yield 'separators' => ['b.a.d.w.o.r.d'];
        yield 'number swaps' => ['B4dw0rd'];
        yield 'full-width letters' => ['ｂａｄｗｏｒｄ'];
        yield 'whole word' => ['the rude one'];
        yield 'whole word next to a digit' => ['Rude1'];
    }

    #[DataProvider('filteredNames')]
    public function testRefusesNamesOnTheSlurFilter(string $name): void
    {
        self::assertSame('That name isn\'t allowed. Pick another.', $this->names()->problem($name));
    }

    public function testAWholeWordInsideALongerWordIsFine(): void
    {
        self::assertNull($this->names()->problem('Prudence'));
    }

    public function testRefusesReservedNames(): void
    {
        self::assertSame('That name is reserved. Pick another.', $this->names()->problem('Admin'));
        self::assertSame('That name is reserved. Pick another.', $this->names()->problem('Head Moderator'));
        self::assertNull($this->names()->problem('Badminton'));
    }

    public function testTheKeyIgnoresCapitalsAndLookalikes(): void
    {
        self::assertSame(PlayerName::key('Ash Ley'), PlayerName::key('  ASH ley '));
        self::assertSame(PlayerName::key('Sam'), PlayerName::key('Ｓａｍ'));
        self::assertNotSame(PlayerName::key('Sam'), PlayerName::key('Sam 2'));
    }

    public function testCleanTrimsAndComposes(): void
    {
        self::assertSame('José', PlayerName::clean("  Jose\u{0301} "));
    }

    private function names(): PlayerName
    {
        return new PlayerName(
            new WordFilter(['contains' => ['badword'], 'whole_word' => ['rude']]),
            new WordFilter(['contains' => ['moderator'], 'whole_word' => ['admin']]),
        );
    }
}
