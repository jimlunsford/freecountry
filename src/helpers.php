<?php

declare(strict_types=1);

/**
 * Global helpers that templates use on every line.
 *
 * Keep this file tiny. Anything that needs app state belongs on the View object instead.
 */

if (!function_exists('e')) {
    /**
     * Escape a value for HTML text or a quoted HTML attribute.
     *
     * Every value printed in a template goes through this function. Always quote attributes.
     * Never print user data inside a script or style block, even escaped.
     */
    function e(string|int|float|\Stringable|null $value): string
    {
        if ($value === null) {
            return '';
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
