<?php

declare(strict_types=1);

namespace FreeCountry\Design;

/**
 * The color tokens from public/assets/css/app.css, with WCAG contrast math.
 *
 * The CSS file is the single source of truth for colors. This class reads the
 * --color-* variables from its :root block, so a test can prove every pairing
 * still passes WCAG AA after any color change, and the style guide can show the ratios.
 *
 * Write colors in app.css as 6-digit hex (#a9451e) so they can be read here.
 */
final class Palette
{
    /** WCAG AA minimum for normal-size text. */
    public const TEXT_MINIMUM = 4.5;

    /** WCAG AA minimum for borders, bar segments, focus rings and other non-text parts. */
    public const NON_TEXT_MINIMUM = 3.0;

    /**
     * Every text color on every background it appears on: [text, background, where].
     */
    public const TEXT_PAIRS = [
        ['color-text', 'color-bg', 'Story text and headings on the page'],
        ['color-text', 'color-surface', 'Text on panels and the tab bar'],
        ['color-text', 'color-surface-raised', 'Text on raised panels and HUD labels'],
        ['color-text-muted', 'color-bg', 'Labels and secondary text on the page'],
        ['color-text-muted', 'color-surface', 'Inactive tab labels and panel captions'],
        ['color-text-muted', 'color-surface-raised', 'Captions on raised panels'],
        ['color-text', 'color-action', 'Main action button label'],
        ['color-text', 'color-action-pressed', 'Main action button label while pressed'],
        ['color-action-text', 'color-bg', 'Links and rust highlights on the page'],
        ['color-action-text', 'color-surface', 'Links and rust highlights on panels'],
        ['color-threat', 'color-bg', 'Threats and damage on the page'],
        ['color-threat', 'color-surface', 'Damage in the combat log'],
        ['color-player', 'color-bg', 'Player and health readouts on the page'],
        ['color-player', 'color-surface', 'Healing in the combat log'],
        ['color-loot', 'color-bg', 'Loot on the page'],
        ['color-loot', 'color-surface', 'Loot in the combat log and supplies in the status strip'],
        ['color-loot', 'color-surface-raised', 'The tag on a drop\'s panel'],
        ['color-disabled-text', 'color-disabled-bg', 'Disabled button label'],
        ['color-disabled-text', 'color-surface', 'Unavailable tab label in the tab bar'],
    ];

    /**
     * Non-text parts and what they sit next to: [part, neighbor, what].
     */
    public const NON_TEXT_PAIRS = [
        ['color-action', 'color-bg', 'Main action button against the page'],
        ['color-action-edge', 'color-bg', 'Button edge and the active tab marker'],
        ['color-line-strong', 'color-bg', 'Input and secondary button borders'],
        ['color-line-strong', 'color-surface', 'Input borders on panels'],
        ['color-text', 'color-bg', 'Keyboard focus ring'],
        ['color-player', 'color-line', 'Lit health segment beside an unlit one'],
        ['color-threat-fill', 'color-line', 'Lit threat segment beside an unlit one'],
        ['color-threat-fill', 'color-bg', 'Lit threat segment against the page'],
        ['color-loot', 'color-line', 'Lit loot segment beside an unlit one'],
        ['color-action-edge', 'color-surface', 'Picked choice edge and radio on a choice card, a picked reaction\'s edge and the new replies number\'s edge on the tab bar'],
        ['color-threat-fill', 'color-surface', 'Radio intercept edge and signal square'],
        ['color-player', 'color-surface', 'Level-up banner and second wind panel edges'],
        ['color-loot', 'color-surface', 'Drop and board panel edges, and an event post\'s edge on the radio net'],
        ['color-text-muted', 'color-line', 'Lit neutral segment beside an unlit one'],
        ['color-action-edge', 'color-surface-raised', 'Marker on the holding page chip, and the new replies number\'s edge on the Radio net button'],
        ['color-text', 'color-action', 'Check mark on the player\'s own reaction'],
    ];

    /**
     * @param array<string, string> $colors Token name without the leading dashes, mapped to #rrggbb.
     */
    public function __construct(private readonly array $colors)
    {
    }

    public static function fromFile(string $cssFile): self
    {
        $css = file_get_contents($cssFile);
        if ($css === false) {
            throw new \RuntimeException(sprintf('Could not read %s.', $cssFile));
        }

        return self::fromCss($css);
    }

    /**
     * Read the --color-* tokens from the first :root block.
     */
    public static function fromCss(string $css): self
    {
        if (preg_match('/:root\s*\{(.*?)\}/s', $css, $root) !== 1) {
            throw new \RuntimeException('No :root block found in the CSS.');
        }

        preg_match_all('/--(color-[a-z0-9-]+)\s*:\s*(#[0-9a-fA-F]{6})\s*;/', $root[1], $matches, PREG_SET_ORDER);

        $colors = [];
        foreach ($matches as $match) {
            $colors[$match[1]] = strtolower($match[2]);
        }

        return new self($colors);
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        return $this->colors;
    }

    public function hex(string $token): string
    {
        return $this->colors[$token]
            ?? throw new \OutOfBoundsException(sprintf('No color token --%s in the palette.', $token));
    }

    public function contrast(string $tokenA, string $tokenB): float
    {
        return self::ratio($this->hex($tokenA), $this->hex($tokenB));
    }

    /**
     * WCAG 2 contrast ratio between two #rrggbb colors, from 1 to 21.
     */
    public static function ratio(string $hexA, string $hexB): float
    {
        $a = self::luminance($hexA);
        $b = self::luminance($hexB);

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /**
     * WCAG 2 relative luminance of a #rrggbb color, from 0 (black) to 1 (white).
     */
    public static function luminance(string $hex): float
    {
        if (preg_match('/\A#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})\z/i', $hex, $parts) !== 1) {
            throw new \InvalidArgumentException(sprintf('Not a #rrggbb color: %s', $hex));
        }

        $channel = static function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel($parts[1]) + 0.7152 * $channel($parts[2]) + 0.0722 * $channel($parts[3]);
    }
}
