<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Support;

/**
 * The rules every page a player sees keeps, read from its HTML (docs/decisions.md, decision 100).
 * Browser holds each page a flow test opens to them, so a new screen is checked from its first test.
 *
 * The dev tools and the style guide are left out until Phase 5, prompt 1c brings them up to date.
 */
final class PageRules
{
    private const LEFT_OUT = ['/dev/', '/styleguide'];

    /** The most characters in a line that reads as a label, however it ends. */
    private const LABEL = 40;

    /** The most in one that doesn't end like a sentence. */
    private const LINE = 80;

    /** What a line of text right above a heading can share a plain wrapper with. */
    private const WRAPPERS = ['div', 'header', 'hgroup'];

    /** An element that is one of these, or holds one, is more than a line of text. */
    private const NOT_A_LINE = ['img', 'svg', 'button', 'input', 'select', 'textarea', 'form', 'table', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'];

    private readonly \DOMXPath $page;

    private function __construct(private readonly string $path, string $html)
    {
        $document = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8">' . $html);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $this->page = new \DOMXPath($document);
    }

    /**
     * What a page gets wrong, in words. Empty when it keeps every rule.
     *
     * @return list<string>
     */
    public static function problems(string $path, string $html): array
    {
        foreach (self::LEFT_OUT as $start) {
            if (str_starts_with($path, $start)) {
                return [];
            }
        }
        $rules = new self($path, $html);

        return [...$rules->headings(), ...$rules->ids(), ...$rules->rust(), ...$rules->off(), ...$rules->eyebrows()];
    }

    /**
     * One h1, first, and no heading level skipped on the way down.
     *
     * @return list<string>
     */
    private function headings(): array
    {
        $problems = [];
        $above = 0;
        $first = 0;
        foreach ($this->allHeadings() as $heading) {
            $level = (int) substr($heading->nodeName, 1);
            $first += $level === 1 ? 1 : 0;
            if ($level > $above + 1) {
                $problems[] = sprintf('A heading level is skipped: "%s" is an h%d %s.', self::words($heading), $level, $above === 0 ? 'with no h1 before it' : 'after an h' . $above);
            }
            $above = $level;
        }
        if ($first !== 1) {
            $problems[] = sprintf('A page has one h1. This one has %d.', $first);
        }

        return $problems;
    }

    /**
     * No id twice, and every label and description points to something on the page.
     *
     * @return list<string>
     */
    private function ids(): array
    {
        $problems = [];
        $ids = [];
        foreach ($this->all('//*[@id]') as $element) {
            $id = $element->getAttribute('id');
            if (isset($ids[$id])) {
                $problems[] = sprintf('The id "%s" is on the page twice.', $id);
            }
            $ids[$id] = true;
        }
        foreach (['for', 'aria-labelledby', 'aria-describedby'] as $attribute) {
            foreach ($this->all('//*[@' . $attribute . ']') as $element) {
                $names = preg_split('/\s+/', trim($element->getAttribute($attribute)));
                foreach ($names === false ? [] : $names as $name) {
                    if (!isset($ids[$name])) {
                        $problems[] = sprintf('%s="%s" points to nothing on the page.', $attribute, $name);
                    }
                }
            }
        }

        return $problems;
    }

    /**
     * Rust is what to do next, once a screen. Four screens can have more: the town when a boss is
     * ready, the front page with its second Enlist, and the swap screen and the garage, where every
     * upgrade has its own.
     *
     * @return list<string>
     */
    private function rust(): array
    {
        $rust = $this->all('//*[' . self::has('btn--primary') . ']');
        $boss = $this->all('//*[' . self::has('btn--primary') . ' and ' . self::has('scr__run') . ']');
        $most = match ($this->path) {
            '/town' => $boss === [] ? 1 : 2,
            '/' => 2,
            '/gear/swap', '/shop' => PHP_INT_MAX,
            default => 1,
        };

        return count($rust) <= $most ? [] : [sprintf(
            'Rust is what to do next, once a screen. Here it is on %s.',
            implode(' and ', array_map(static fn (\DOMElement $button): string => '"' . self::words($button) . '"', $rust)),
        )];
    }

    /**
     * A button that's off is never rust, and its note says why it's off.
     *
     * @return list<string>
     */
    private function off(): array
    {
        $problems = [];
        foreach ($this->all('//*[@disabled or @aria-disabled="true"]') as $button) {
            if (in_array('btn--primary', self::classes($button), true)) {
                $problems[] = sprintf('"%s" is off, so it can\'t be rust.', self::words($button));
            }
            $notes = array_filter($this->all('.//*[' . self::has('btn__note') . ']', $button), static fn (\DOMElement $note): bool => self::words($note) !== '');
            if ($notes === []) {
                $problems[] = sprintf('"%s" is off and doesn\'t say why.', self::words($button));
            }
        }

        return $problems;
    }

    /**
     * No eyebrow: no short line of text right above a heading, unless only a screen reader gets it.
     *
     * @return list<string>
     */
    private function eyebrows(): array
    {
        $problems = [];
        foreach ($this->allHeadings() as $heading) {
            $line = $this->lineAbove($heading);
            $length = mb_strlen($line);
            $sentence = preg_match('/[.!?]\z/', $line) === 1;
            if ($length > 0 && ($length <= self::LABEL || ($length <= self::LINE && !$sentence))) {
                $problems[] = sprintf('An eyebrow: "%s" sits right above the heading "%s".', $line, self::words($heading));
            }
        }

        return $problems;
    }

    /**
     * The text right above a heading, in the same block of the page. Empty when nothing is above it, or
     * when what's there is more than text, like the picture with its tags.
     */
    private function lineAbove(\DOMElement $heading): string
    {
        $at = $heading;
        while (true) {
            for ($before = $at->previousSibling; $before !== null; $before = $before->previousSibling) {
                if ($before instanceof \DOMElement && $this->all('descendant-or-self::*[self::' . implode(' or self::', self::NOT_A_LINE) . ']', $before) !== []) {
                    return '';
                }
                $line = self::words($before);
                if ($line !== '') {
                    return $line;
                }
            }
            $parent = $at->parentNode;
            if (!$parent instanceof \DOMElement || !in_array($parent->nodeName, self::WRAPPERS, true)) {
                return '';
            }
            $at = $parent;
        }
    }

    /**
     * What a player sees of a node's text: nothing that only a screen reader gets.
     */
    private static function words(\DOMNode $node): string
    {
        if ($node instanceof \DOMElement && in_array('sr-only', self::classes($node), true)) {
            return '';
        }
        if ($node instanceof \DOMText) {
            return trim((string) preg_replace('/\s+/u', ' ', $node->data));
        }
        $words = [];
        foreach ($node->childNodes as $child) {
            $words[] = self::words($child);
        }

        return implode(' ', array_filter($words, static fn (string $word): bool => $word !== ''));
    }

    /**
     * @return list<string>
     */
    private static function classes(\DOMElement $element): array
    {
        $classes = preg_split('/\s+/', trim($element->getAttribute('class')));

        return $classes === false ? [] : $classes;
    }

    /**
     * The XPath test for one class among an element's.
     */
    private static function has(string $class): string
    {
        return sprintf('contains(concat(" ", normalize-space(@class), " "), " %s ")', $class);
    }

    /**
     * @return list<\DOMElement>
     */
    private function allHeadings(): array
    {
        return $this->all('//h1|//h2|//h3|//h4|//h5|//h6');
    }

    /**
     * @return list<\DOMElement> In page order.
     */
    private function all(string $query, ?\DOMElement $in = null): array
    {
        $found = $this->page->query($query, $in);
        if ($found === false) {
            throw new \LogicException('Bad XPath: ' . $query);
        }
        $elements = [];
        foreach ($found as $node) {
            if ($node instanceof \DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }
}
