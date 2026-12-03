<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Support;

use PHPUnit\Framework\TestCase;

/**
 * e() is the one way templates print values.
 */
final class EscapeTest extends TestCase
{
    public function testEscapesMarkup(): void
    {
        self::assertSame(
            '&lt;script&gt;alert(&quot;hi&quot;)&lt;/script&gt;',
            e('<script>alert("hi")</script>'),
        );
    }

    public function testEscapesBothKindsOfQuote(): void
    {
        self::assertSame('&quot;double&quot; &#039;single&#039;', e('"double" \'single\''));
    }

    public function testEscapesAmpersandsEvenWhenAlreadyEscaped(): void
    {
        self::assertSame('Rock &amp;amp; Roll', e('Rock &amp; Roll'));
    }

    public function testNullPrintsNothing(): void
    {
        self::assertSame('', e(null));
    }

    public function testNumbersPrintAsText(): void
    {
        self::assertSame('42', e(42));
        self::assertSame('-7', e(-7));
        self::assertSame('1.5', e(1.5));
    }

    public function testStringableObjectsAreEscaped(): void
    {
        $value = new class () implements \Stringable {
            public function __toString(): string
            {
                return '<b>bold</b>';
            }
        };

        self::assertSame('&lt;b&gt;bold&lt;/b&gt;', e($value));
    }

    public function testBrokenUtf8IsReplacedNotDropped(): void
    {
        // Dropping the whole string would hide text; replacing the bad byte keeps the rest.
        self::assertSame("ok \u{FFFD} ok", e("ok \xC3 ok"));
    }

    public function testPlainTextIsUnchanged(): void
    {
        self::assertSame('Columbus, Indiana. 0400 EST', e('Columbus, Indiana. 0400 EST'));
    }
}
