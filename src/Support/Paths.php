<?php

declare(strict_types=1);

namespace FreeCountry\Support;

/**
 * Small, dependency-free path helpers.
 *
 * These work on paths that may not exist yet (a log file before its first write),
 * so they normalize the string instead of calling realpath().
 */
final class Paths
{
    public static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, '/')
            || str_starts_with($path, '\\')
            || preg_match('#\A[A-Za-z]:[\\\\/]#', $path) === 1;
    }

    /**
     * Collapse "." and ".." segments and unify separators. The path must be absolute.
     */
    public static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', $path);
        $prefix = '';
        if (preg_match('#\A([A-Za-z]:)/#', $path, $match) === 1) {
            $prefix = $match[1];
            $path = substr($path, 2);
        }

        $parts = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $segment;
        }

        return $prefix . '/' . implode('/', $parts);
    }

    /**
     * True when $path is $directory itself or anything inside it.
     */
    public static function isInside(string $path, string $directory): bool
    {
        $path = self::normalize(self::resolveLinks($path));
        $directory = rtrim(self::normalize(self::resolveLinks($directory)), '/');

        return $path === $directory || str_starts_with($path, $directory . '/');
    }

    /**
     * Resolve symlinks for the part of the path that exists, so a link cannot hide a location.
     */
    private static function resolveLinks(string $path): string
    {
        $real = realpath($path);
        if ($real !== false) {
            return $real;
        }

        $parent = dirname($path);
        if ($parent === $path) {
            return $path;
        }

        return rtrim(self::resolveLinks($parent), '/\\') . '/' . basename($path);
    }
}
