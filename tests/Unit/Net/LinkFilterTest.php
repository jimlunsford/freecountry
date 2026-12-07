<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Net;

use FreeCountry\Net\LinkFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The link filter (decision 79): anything that reads as a web address, and false catches kept rare.
 * It reads the real list of top-level domains in config/net.php.
 */
final class LinkFilterTest extends TestCase
{
    private static function filter(): LinkFilter
    {
        $net = require dirname(__DIR__, 3) . '/config/net.php';
        self::assertIsArray($net);
        $domains = $net['link_domains'] ?? null;
        self::assertIsArray($domains);

        return new LinkFilter(array_values(array_filter($domains, 'is_string')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function links(): iterable
    {
        yield 'https' => ['See https://example.com/page'];
        yield 'http in capitals' => ['HTTP://EXAMPLE.ORG'];
        yield 'a scheme with no slashes' => ['mailto:someone'];
        yield 'javascript with slashes' => ['javascript://x'];
        yield 'any scheme with slashes' => ['ftp://files and git+ssh://repo'];
        yield 'www' => ['go to www.example and look'];
        yield 'a bare domain' => ['example.com has the maps'];
        yield 'a domain with a path' => ['bit.ly/abc'];
        yield 'a domain at the end' => ['Check example.net.'];
        yield 'a subdomain' => ['news.example.co.uk'];
        yield 'an email address' => ['write to someone@example.org'];
        yield 'capitals' => ['EXAMPLE.COM'];
        yield 'an address by numbers' => ['192.0.2.7/admin'];
        yield 'a full-width dot' => ["example\u{FF0E}com"];
        yield 'an ideographic full stop' => ["example\u{3002}com"];
        yield 'full-width letters' => ["\u{FF45}\u{FF58}\u{FF41}\u{FF4D}\u{FF50}\u{FF4C}\u{FF45}.com"];
        yield 'a domain in another script' => ["\u{043F}\u{0440}\u{0438}\u{043C}\u{0435}\u{0440}.ru"];
    }

    #[DataProvider('links')]
    public function testItCatchesWebAddresses(string $text): void
    {
        self::assertTrue(self::filter()->matches($text), $text);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ordinaryLines(): iterable
    {
        yield 'Columbus, Ind.' => ['Columbus, Ind.'];
        yield 'St. Louis' => ['Moving to St. Louis tomorrow.'];
        yield 'e.g.' => ['Bring supplies, e.g. bandages.'];
        yield 'U.S.' => ['The U.S. Army is gone.'];
        yield 'a decimal' => ['The depot is 1.5 miles out.'];
        yield 'Mr.' => ['Mr. Smith said so.'];
        yield 'i.e.' => ['Pack light, i.e. one bag.'];
        yield 'a.m. and p.m.' => ['Since 6 a.m. and until 4 p.m.'];
        yield 'a missed space after a full stop' => ['We held it.It was close.'];
        yield 'a missed space before me' => ['Ammo is low.Me too.'];
        yield 'a time with a dot' => ['Rally at 14.30 by the river.'];
        yield 'a version' => ['Patch 0.5 is out.'];
        yield 'an ellipsis' => ['Wait... nothing.'];
        yield 'a word with a colon' => ['Note: the bridge is out.'];
        yield 'a time with a colon' => ['Moving at 04:00.'];
        yield 'a name' => ['Sam is late.'];
        yield 'dates' => ['Back on 12.06.2026.'];
        yield 'data and a colon' => ['Intel data: two trucks.'];
        yield 'file and a colon' => ['On file: three names.'];
    }

    #[DataProvider('ordinaryLines')]
    public function testOrdinaryLinesGoOut(string $text): void
    {
        self::assertFalse(self::filter()->matches($text), $text);
    }

    public function testOnlyHttpHttpsFtpAndMailtoCountWithNoSlashes(): void
    {
        $filter = self::filter();

        foreach (['http:x', 'https:x', 'ftp:x', 'mailto:x', 'data://x', 'file:///x', 'javascript://x'] as $text) {
            self::assertTrue($filter->matches($text), $text);
        }
        foreach (['data:x', 'file:x', 'javascript:x', 'Data: two trucks.', 'FILE: three names.'] as $text) {
            self::assertFalse($filter->matches($text), $text);
        }
    }

    public function testWithNoDomainsOnlySchemesAndAddressesCount(): void
    {
        $filter = new LinkFilter([]);

        self::assertFalse($filter->matches('example.com'));
        self::assertTrue($filter->matches('https://x'));
        self::assertTrue($filter->matches('www.x'));
        self::assertTrue($filter->matches('10.0.0.1'));
    }
}
