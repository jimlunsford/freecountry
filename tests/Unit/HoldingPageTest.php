<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit;

use FreeCountry\Design\Palette;
use PHPUnit\Framework\TestCase;

/**
 * The holding page on freecountrygame.com: static HTML and CSS, served by nginx with the same
 * Content-Security-Policy as the game, so it must follow the same rules.
 */
final class HoldingPageTest extends TestCase
{
    private const PUBLIC = __DIR__ . '/../../public';
    private const PAGE = self::PUBLIC . '/holding/index.html';
    private const CSS = self::PUBLIC . '/assets/css/holding.css';

    public function testItSaysWhatThePageIsFor(): void
    {
        $page = $this->page();
        $text = preg_replace('/\s+/', ' ', $page->textContent);

        self::assertSame('Free Country', $this->xpath($page)->evaluate('normalize-space(//h1)'));
        foreach (['They took Columbus. Take it back.', 'Coming soon'] as $line) {
            self::assertStringContainsString($line, (string) $text);
        }
    }

    public function testItLinksToTheRepoTheCompanyAndJim(): void
    {
        $links = [];
        foreach ($this->page()->getElementsByTagName('a') as $link) {
            $links[$link->getAttribute('href')] = trim((string) preg_replace('/\s+/', ' ', $link->textContent));
        }

        self::assertArrayHasKey('https://github.com/jimlunsford/freecountry', $links);
        self::assertSame('Phoenix 2:33 LLC', $links['https://phoenix233.com'] ?? null);
        self::assertSame('Jim Lunsford', $links['https://jimlunsford.com'] ?? null);
    }

    public function testItReadsTheCopyrightLineThenTheCreditLine(): void
    {
        $xpath = $this->xpath($this->page());
        $text = [
            $xpath->evaluate('normalize-space(//footer/p[1])'),
            $xpath->evaluate('normalize-space(//footer/p[2])'),
        ];

        self::assertSame([
            "Copyright \u{00A9} 2026 Jim Lunsford. All rights reserved.",
            'A Phoenix 2:33 LLC Project.',
        ], $text);
        self::assertSame(2, (int) $xpath->evaluate('count(//footer/p)'));
    }

    public function testThemeColorMatchesThePageBackground(): void
    {
        $palette = Palette::fromFile(self::PUBLIC . '/assets/css/app.css');
        $themeColor = $this->xpath($this->page())->evaluate('string(//meta[@name="theme-color"]/@content)');

        self::assertSame($palette->hex('color-bg'), $themeColor);
    }

    public function testItHasNoScriptsInlineStylesOrEventHandlers(): void
    {
        $html = $this->read(self::PAGE);

        self::assertDoesNotMatchRegularExpression('/<script\b/i', $html, 'The holding page needs no JavaScript.');
        self::assertDoesNotMatchRegularExpression('/<style\b/i', $html);
        self::assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $html);
        self::assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $html);
    }

    public function testItLoadsNothingFromOutsideTheSite(): void
    {
        $page = $this->page();
        $resources = $this->xpath($page)->query('//link/@href | //*[@src]/@src | //*[@srcset]/@srcset');
        self::assertNotFalse($resources);
        self::assertGreaterThan(0, $resources->length);

        foreach ($resources as $resource) {
            $url = (string) $resource->nodeValue;
            self::assertMatchesRegularExpression('#\A/(?!/)#', $url, $url . ' must be a path on this site.');
            self::assertFileExists(self::PUBLIC . (string) strtok($url, '?'), $url . ' points at a file that does not exist.');
        }

        $css = $this->read(self::CSS);
        self::assertStringNotContainsString('@import', $css);
        self::assertDoesNotMatchRegularExpression('/url\(\s*[\'"]?(?:[a-z]+:|\/\/)/i', $css, 'holding.css must load nothing from outside.');
    }

    public function testItsStylesUseOnlyTheColorTokens(): void
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $this->read(self::CSS));

        self::assertDoesNotMatchRegularExpression('/#[0-9a-f]{3,8}\b/i', $css, 'Use a --color-* token, not a hex color.');
        self::assertDoesNotMatchRegularExpression('/\bhsla?\(/i', $css);
        // Black, see-through, is allowed for shading only, like app.css.
        preg_match_all('/\brgba?\(([^)]*)\)/i', $css, $colors);
        foreach ($colors[1] as $color) {
            self::assertMatchesRegularExpression('#\A0 0 0 / \d+%\z#', trim($color), 'Only see-through black is allowed: ' . $color);
        }
        self::assertDoesNotMatchRegularExpression('/font-size:\s*[\d.]+px/i', $css, 'Font sizes are in rem.');
    }

    private function page(): \DOMDocument
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        // The XML hint makes libxml read the file as UTF-8, so the copyright sign survives.
        $loaded = $document->loadHTML('<?xml encoding="UTF-8">' . $this->read(self::PAGE));
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        self::assertTrue($loaded);

        return $document;
    }

    private function xpath(\DOMDocument $document): \DOMXPath
    {
        return new \DOMXPath($document);
    }

    private function read(string $file): string
    {
        $text = file_get_contents($file);
        self::assertIsString($text, 'Could not read ' . $file);

        return $text;
    }
}
