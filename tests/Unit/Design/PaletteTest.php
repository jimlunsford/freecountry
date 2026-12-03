<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Design;

use FreeCountry\Controller\StyleGuideController;
use FreeCountry\Design\Palette;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every color pairing in the interface passes WCAG AA, and the color tokens stay tidy.
 */
final class PaletteTest extends TestCase
{
    private const CSS = __DIR__ . '/../../../public/assets/css/app.css';

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function textPairs(): iterable
    {
        foreach (Palette::TEXT_PAIRS as [$fg, $bg, $use]) {
            yield $use => [$fg, $bg];
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function nonTextPairs(): iterable
    {
        foreach (Palette::NON_TEXT_PAIRS as [$fg, $bg, $use]) {
            yield $use => [$fg, $bg];
        }
    }

    #[DataProvider('textPairs')]
    public function testTextPairsPassAA(string $fg, string $bg): void
    {
        $ratio = self::palette()->contrast($fg, $bg);

        self::assertGreaterThanOrEqual(
            Palette::TEXT_MINIMUM,
            $ratio,
            sprintf('--%s on --%s is %.2f:1. Text needs %.1f:1.', $fg, $bg, $ratio, Palette::TEXT_MINIMUM),
        );
    }

    #[DataProvider('nonTextPairs')]
    public function testNonTextPairsPassAA(string $fg, string $bg): void
    {
        $ratio = self::palette()->contrast($fg, $bg);

        self::assertGreaterThanOrEqual(
            Palette::NON_TEXT_MINIMUM,
            $ratio,
            sprintf('--%s next to --%s is %.2f:1. Non-text parts need %.1f:1.', $fg, $bg, $ratio, Palette::NON_TEXT_MINIMUM),
        );
    }

    public function testTheMathMatchesKnownValues(): void
    {
        self::assertEqualsWithDelta(21.0, Palette::ratio('#000000', '#ffffff'), 0.001);
        self::assertEqualsWithDelta(1.0, Palette::ratio('#777777', '#777777'), 0.001);
        self::assertEqualsWithDelta(4.48, Palette::ratio('#777777', '#ffffff'), 0.01);
    }

    public function testEveryTokenIsUsedByTheStylesheet(): void
    {
        $css = (string) file_get_contents(self::CSS);

        foreach (array_keys(self::palette()->all()) as $token) {
            self::assertStringContainsString('var(--' . $token . ')', $css, sprintf('--%s is never used.', $token));
        }
    }

    public function testEveryTokenHasARoleInTheStyleGuide(): void
    {
        self::assertSame(
            array_keys(self::palette()->all()),
            array_keys(StyleGuideController::ROLES),
        );
    }

    public function testEveryTokenHasStyleGuideClasses(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../../public/assets/css/styleguide.css');

        foreach (array_keys(self::palette()->all()) as $token) {
            self::assertStringContainsString('.fg--' . $token . ' {', $css);
            self::assertStringContainsString('.bg--' . $token . ' {', $css);
        }
    }

    public function testTheBrowserThemeColorMatchesThePage(): void
    {
        $layout = (string) file_get_contents(__DIR__ . '/../../../templates/layout.php');

        self::assertSame(1, preg_match('/<meta name="theme-color" content="(#[0-9a-f]{6})">/', $layout, $match));
        self::assertSame(self::palette()->hex('color-bg'), $match[1]);
    }

    private static function palette(): Palette
    {
        return Palette::fromFile(self::CSS);
    }
}
