<?php

declare(strict_types=1);

namespace FreeCountry\Support;

/**
 * File system helpers.
 */
final class Files
{
    /**
     * Files matching a glob pattern, sorted. An unreadable folder gives an empty list.
     *
     * @return list<string>
     */
    public static function glob(string $pattern): array
    {
        $files = glob($pattern);
        if ($files === false) {
            return [];
        }

        sort($files);

        return $files;
    }
}
