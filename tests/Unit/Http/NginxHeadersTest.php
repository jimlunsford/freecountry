<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Http;

use FreeCountry\Http\SecurityHeaders;
use PHPUnit\Framework\TestCase;

/**
 * nginx serves static files, redirects and its own errors without PHP, so it sends the security
 * headers itself from deploy/examples/nginx/freecountry-headers.conf. That file must say exactly
 * what the game says, plus HSTS.
 */
final class NginxHeadersTest extends TestCase
{
    private const SNIPPET = __DIR__ . '/../../../deploy/examples/nginx/freecountry-headers.conf';
    private const HSTS = 'max-age=604800';

    public function testTheSnippetSendsTheGamesHeadersPlusHsts(): void
    {
        $expected = ['Strict-Transport-Security' => self::HSTS] + SecurityHeaders::all();

        self::assertSame($expected, $this->headers());
    }

    public function testHstsIsOneWeekWithNoSubdomainsAndNoPreload(): void
    {
        $hsts = $this->headers()['Strict-Transport-Security'] ?? '';

        self::assertSame(self::HSTS, $hsts);
        self::assertStringNotContainsStringIgnoringCase('includeSubDomains', $hsts);
        self::assertStringNotContainsStringIgnoringCase('preload', $hsts);
    }

    public function testTheSiteFilesSendHstsWhereTheSnippetIsNotIncluded(): void
    {
        // The front controller location adds its own header, so it must repeat HSTS by hand.
        $site = (string) file_get_contents(__DIR__ . '/../../../deploy/examples/nginx/dev-site.conf');

        self::assertStringContainsString('add_header Strict-Transport-Security "' . self::HSTS . '" always;', $site);
    }

    /**
     * @return array<string, string> Header name to value, in file order.
     */
    private function headers(): array
    {
        $text = file_get_contents(self::SNIPPET);
        self::assertIsString($text);

        $headers = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            self::assertSame(1, preg_match('/\Aadd_header ([A-Za-z-]+) "([^"]*)" always;\z/', $line, $match), 'Not a plain add_header line: ' . $line);
            self::assertArrayNotHasKey($match[1], $headers, $match[1] . ' is set twice.');
            $headers[$match[1]] = $match[2];
        }

        return $headers;
    }
}
