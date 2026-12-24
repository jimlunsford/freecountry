<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Support;

use FreeCountry\Tests\Support\PageRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The checker behind the rules for every page: a page that keeps them passes, and each rule catches a
 * page that breaks it. The flow tests' browser runs it on every page they open.
 */
final class PageRulesTest extends TestCase
{
    private const GOOD = <<<'HTML'
        <!doctype html><html lang="en"><body><main>
        <header><figure><img src="camp.svg" alt="A camp."><span>Live</span></figure><h1 id="name">Camp</h1><p class="sr-only">Day 2</p></header>
        <section aria-labelledby="bag"><div><h2 id="bag">Bag</h2><p>Half full</p></div>
        <form><label for="amount">How many</label><p id="help">Up to 9.</p><input id="amount" aria-describedby="help"></form></section>
        <p class="sr-only">Only heard</p><span></span><h2>Tent</h2><h3>Rope</h3>
        <p>The rope holds the tent up, and the tent keeps the rain out.</p><h2>Fire</h2>
        <a class="btn btn--primary" href="/go">Go</a>
        <button class="btn" type="button" aria-disabled="true"><span>Rest</span><span class="btn__note">Not tired</span></button>
        <button class="btn" type="submit" disabled><span>Sing</span><span class="btn__note">Too late</span></button>
        </main></body></html>
        HTML;

    public function testAPageThatKeepsEveryRulePasses(): void
    {
        self::assertSame([], PageRules::problems('/camp', self::GOOD));
    }

    /**
     * @return iterable<string, array{string, string, list<string>}>
     */
    public static function broken(): iterable
    {
        yield 'no h1' => ['<h1 id="name">Camp</h1>', '', [
            'A heading level is skipped: "Bag" is an h2 with no h1 before it.',
            'A page has one h1. This one has 0.',
        ]];
        yield 'two h1s' => ['<h2>Tent</h2>', '<h1>Tent</h1><h2>Pegs</h2>', ['A page has one h1. This one has 2.']];
        yield 'a level skipped' => ['<h3>Rope</h3>', '<h4>Rope</h4>', ['A heading level is skipped: "Rope" is an h4 after an h2.']];
        yield 'an id twice' => ['<h2>Tent</h2>', '<h2 id="bag">Tent</h2>', ['The id "bag" is on the page twice.']];
        yield 'a label for nothing' => ['for="amount"', 'for="count"', ['for="count" points to nothing on the page.']];
        yield 'a name that is not there' => ['aria-labelledby="bag"', 'aria-labelledby="bag sack"', ['aria-labelledby="sack" points to nothing on the page.']];
        yield 'a description that is not there' => ['aria-describedby="help"', 'aria-describedby="hint"', ['aria-describedby="hint" points to nothing on the page.']];
        yield 'two rust buttons' => ['<a class="btn btn--primary" href="/go">Go</a>', '<a class="btn btn--primary" href="/go">Go</a><a class="btn btn--primary" href="/stay">Stay</a>', [
            'Rust is what to do next, once a screen. Here it is on "Go" and "Stay".',
        ]];
        yield 'off and rust' => ['<a class="btn btn--primary" href="/go">Go</a>', '<button class="btn btn--primary" disabled><span>Go</span> <span class="btn__note">Raining</span></button>', [
            '"Go Raining" is off, so it can\'t be rust.',
        ]];
        yield 'off with no note' => ['<span class="btn__note">Not tired</span>', '', ['"Rest" is off and doesn\'t say why.']];
        yield 'off with an empty note' => ['<span class="btn__note">Too late</span>', '<span class="btn__note"> </span>', ['"Sing" is off and doesn\'t say why.']];
        yield 'an eyebrow' => ['<h2>Tent</h2>', '<p class="label">Your things</p><h2>Tent</h2>', ['An eyebrow: "Your things" sits right above the heading "Tent".']];
        yield 'an eyebrow outside the heading\'s wrapper' => ['<h2>Tent</h2>', '<p>Your things.</p><div><header><h2>Tent</h2></header></div>', ['An eyebrow: "Your things." sits right above the heading "Tent".']];
        yield 'an eyebrow only screen readers miss' => ['<h2>Tent</h2>', '<p aria-hidden="true">01</p><h2>Tent</h2>', ['An eyebrow: "01" sits right above the heading "Tent".']];
        yield 'a long eyebrow' => ['<h2>Tent</h2>', '<p>North field, second row, night 3 of 7, with rain</p><h2>Tent</h2>', ['An eyebrow: "North field, second row, night 3 of 7, with rain" sits right above the heading "Tent".']];
    }

    /**
     * @param list<string> $problems
     */
    #[DataProvider('broken')]
    public function testEachRuleCatchesAPageThatBreaksIt(string $good, string $bad, array $problems): void
    {
        self::assertSame(1, substr_count(self::GOOD, $good));

        self::assertSame($problems, PageRules::problems('/camp', str_replace($good, $bad, self::GOOD)));
    }

    public function testOnlyFourScreensCanHaveMoreRust(): void
    {
        $rust = static fn (int $buttons, string $class = ''): string => str_replace(
            '<a class="btn btn--primary" href="/go">Go</a>',
            str_repeat('<a class="btn ' . $class . ' btn--primary" href="/go">Go</a>', $buttons),
            self::GOOD,
        );

        foreach (['/shop', '/gear/swap'] as $path) {
            self::assertSame([], PageRules::problems($path, $rust(5)), $path);
        }
        self::assertSame([], PageRules::problems('/', $rust(2)), 'The front page has Enlist twice.');
        self::assertCount(1, PageRules::problems('/', $rust(3)));
        self::assertSame([], PageRules::problems('/town', $rust(2, 'scr__run')), 'The town, when a boss is ready.');
        self::assertCount(1, PageRules::problems('/town', $rust(2)), 'And not otherwise.');
        self::assertCount(1, PageRules::problems('/town', $rust(3, 'scr__run')));
        self::assertCount(1, PageRules::problems('/gear', $rust(2)));
    }

    public function testTheDevToolsAndTheStyleGuideAreLeftOutForNow(): void
    {
        $bad = '<p class="label">Tools</p><h3>Tools</h3>';

        self::assertNotSame([], PageRules::problems('/camp', $bad));
        foreach (['/dev/tools', '/dev/net', '/styleguide'] as $path) {
            self::assertSame([], PageRules::problems($path, $bad), $path);
        }
    }
}
