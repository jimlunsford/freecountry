<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

/**
 * Reading values from game forms.
 */
final class Form
{
    /**
     * A whole number of 0 or more from a form, or null. Spaces around it are fine; signs, points
     * and anything past 18 digits are not.
     */
    public static function number(?string $value): ?int
    {
        $value = trim($value ?? '');

        return preg_match('/\A\d{1,18}\z/', $value) === 1 ? (int) $value : null;
    }
}
