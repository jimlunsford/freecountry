<?php

declare(strict_types=1);

namespace FreeCountry\View;

/**
 * URLs for files under public/assets/.
 *
 * Each URL carries the file's modification time (?v=1733200000), so browsers can cache
 * assets for a long time and still pick up a changed file right away.
 */
final class Assets
{
    private const PATH = '#\A[a-z0-9_-]+(?:/[a-z0-9_.-]+)+\z#i';

    public function __construct(private readonly string $publicDir)
    {
    }

    public function url(string $path): string
    {
        $file = $this->path($path);
        $modified = is_file($file) ? filemtime($file) : false;

        return '/assets/' . $path . '?v=' . ($modified === false ? '0' : (string) $modified);
    }

    public function exists(string $path): bool
    {
        return is_file($this->path($path));
    }

    /**
     * The file on disk for an asset path like "css/app.css".
     */
    public function path(string $path): string
    {
        if (preg_match(self::PATH, $path) !== 1 || str_contains($path, '..')) {
            throw new \InvalidArgumentException(sprintf('Bad asset path "%s".', $path));
        }

        return $this->publicDir . '/assets/' . $path;
    }
}
