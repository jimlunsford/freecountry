<?php

declare(strict_types=1);

namespace FreeCountry\View;

use FreeCountry\Support\Files;
use FreeCountry\Support\Logger;

/**
 * The one way to show an image. Every image loads by name from public/assets/art/.
 *
 * Code asks for "scene-town" and never for a file. To swap art, drop in the new file
 * with the same name and delete the old one. No code changes.
 *
 * Formats are tried in this order, so finished art wins over an SVG placeholder
 * that was left behind: avif, webp, png, jpg, svg.
 *
 * Names are lowercase words joined by hyphens, starting with a kind:
 * scene-, portrait-, enemy-, item-, icon-. An unknown name shows the "missing" image
 * and writes a warning to the log, so a typo never breaks a page.
 */
final class Art
{
    public const FORMATS = ['avif', 'webp', 'png', 'jpg', 'svg'];

    public const FALLBACK = 'missing';

    public const NAME = '/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/';

    public function __construct(
        private readonly Assets $assets,
        private readonly ?Logger $logger = null,
    ) {
    }

    /**
     * The file for an art name, like "scene-town.svg", or null if there is none.
     */
    public function file(string $name): ?string
    {
        if (preg_match(self::NAME, $name) !== 1) {
            throw new \InvalidArgumentException(sprintf(
                'Bad art name "%s". Use lowercase words joined by hyphens, like scene-town.',
                $name,
            ));
        }

        foreach (self::FORMATS as $format) {
            if ($this->assets->exists('art/' . $name . '.' . $format)) {
                return $name . '.' . $format;
            }
        }

        return null;
    }

    public function url(string $name): string
    {
        $file = $this->file($name);

        if ($file === null) {
            $this->logger?->warning('Missing art, showing the fallback image.', ['name' => $name]);
            $file = $this->file(self::FALLBACK);
            if ($file === null) {
                throw new \RuntimeException('The fallback art "missing" is gone from public/assets/art/.');
            }
        }

        return $this->assets->url('art/' . $file);
    }

    /**
     * An <img> tag for the art. Every image needs alt text; pass "" only when it is decoration.
     */
    public function img(string $name, string $alt, string $class = ''): string
    {
        return sprintf(
            '<img src="%s" alt="%s"%s decoding="async">',
            e($this->url($name)),
            e($alt),
            $class === '' ? '' : ' class="' . e($class) . '"',
        );
    }

    /**
     * Every art name in the folder, sorted. The style guide shows them all.
     *
     * @return list<string>
     */
    public function names(): array
    {
        $names = [];
        foreach ($this->files() as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME);
            if (preg_match(self::NAME, $name) === 1) {
                $names[$name] = true;
            }
        }

        $names = array_keys($names);
        sort($names);

        return $names;
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        $directory = dirname($this->assets->path('art/' . self::FALLBACK . '.svg'));
        $files = [];
        foreach (self::FORMATS as $format) {
            array_push($files, ...Files::glob($directory . '/*.' . $format));
        }

        return $files;
    }
}
