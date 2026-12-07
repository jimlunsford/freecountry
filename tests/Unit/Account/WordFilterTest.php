<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Account;

use FreeCountry\Account\WordFilter;
use PHPUnit\Framework\TestCase;

/**
 * The word filter on the radio net (decision 87) and for names. Built here with harmless terms: "cat"
 * matches inside a word, "dog" only as a whole word.
 */
final class WordFilterTest extends TestCase
{
    private static function filter(): WordFilter
    {
        return new WordFilter(['contains' => ['cat', 'big bird'], 'whole_word' => ['dog']]);
    }

    public function testOnTheNetASpaceBreaksWords(): void
    {
        $filter = self::filter();

        foreach (['magic attack', 'Magic  attack.', "magic\nattack", 'A comic at noon'] as $text) {
            self::assertFalse($filter->matchesPost($text), $text);
        }
    }

    public function testOnTheNetEachWordIsCheckedWithItsSeparatorsOutAndTheSwapsUndone(): void
    {
        $filter = self::filter();

        foreach (['c a t', 'c.a.t', 'c4t', 'concat', 'CAT', 'c-a-t', 'c @ t', 'c 4 t', 'a c a t', "c\na\nt", 'the c.a.t sat'] as $text) {
            self::assertTrue($filter->matchesPost($text), $text);
        }
        // Only a space breaks a word, so a pair joined by a hyphen is one word.
        self::assertTrue($filter->matchesPost('magic-attack'));
        // Two single letters are no run.
        self::assertFalse($filter->matchesPost('c a'));
    }

    public function testOnTheNetATermWithASpaceMatchesTheWordsInARow(): void
    {
        $filter = self::filter();

        foreach (['A big bird flew over.', 'A big  bird.', "big\nbird", 'A big, bird.', 'b1g b.i.r.d', 'bigbird', 'b i g b i r d'] as $text) {
            self::assertTrue($filter->matchesPost($text), $text);
        }
        foreach (['A big red bird.', 'A big birch.'] as $text) {
            self::assertFalse($filter->matchesPost($text), $text);
        }
    }

    public function testOnTheNetWholeWordsMatchAsTheyDoForNames(): void
    {
        $filter = self::filter();

        foreach (['a dog here', 'dog1', 'D0G', 'hot dog'] as $text) {
            self::assertTrue($filter->matchesPost($text), $text);
            self::assertSame($filter->matches($text), $filter->matchesPost($text), $text);
        }
        foreach (['hotdog', 'dogs', 'd o g'] as $text) {
            self::assertFalse($filter->matchesPost($text), $text);
            self::assertSame($filter->matches($text), $filter->matchesPost($text), $text);
        }
    }

    public function testNamesKeepTheirMatching(): void
    {
        $filter = self::filter();

        // A name is matched whole, with the spaces taken out too.
        foreach (['magic attack', 'c a t', 'c.a.t', 'c4t', 'concat'] as $name) {
            self::assertTrue($filter->matches($name), $name);
        }
        self::assertFalse($filter->matches('Sam Hill'));
    }
}
