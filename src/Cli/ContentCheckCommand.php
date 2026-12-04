<?php

declare(strict_types=1);

namespace FreeCountry\Cli;

use FreeCountry\Content\ContentContract;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\CatalogException;

/**
 * bin/content-check: check a content folder before it goes live.
 *
 * First the format (docs/content-format.md), then what the game reads: every file and line list
 * it needs, and events that match the game logic in config/events.php (ContentContract).
 */
final class ContentCheckCommand
{
    /**
     * @param resource $out
     * @param resource $err
     */
    public function __construct(
        private readonly string $projectRoot,
        private readonly mixed $out,
        private readonly mixed $err,
    ) {
    }

    /**
     * @param list<string> $args Optional folder path. Defaults to content-sample/.
     */
    public function run(array $args): int
    {
        if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
            $this->write($this->out, "Usage: bin/content-check [folder]\n\nChecks a content folder. Defaults to content-sample/.\n");

            return 0;
        }

        if (count($args) > 1) {
            $this->write($this->err, "Give at most one folder.\n");

            return 2;
        }

        $root = $args[0] ?? $this->projectRoot . '/content-sample';
        $loader = new ContentLoader(rtrim($root, '/'));

        $this->write($this->out, sprintf("Checking %s\n", $root));
        $problems = $loader->validate();
        if ($problems === []) {
            try {
                $problems = ContentContract::problems($loader, Catalog::load($this->projectRoot . '/config'));
            } catch (CatalogException $exception) {
                $problems = explode("\n", $exception->getMessage());
            }
        }

        if ($problems === []) {
            $files = 1;
            foreach (ContentLoader::TYPES as $type) {
                $files += count($loader->ids($type));
            }
            $this->write($this->out, sprintf("OK. %d files, no problems.\n", $files));

            return 0;
        }

        $this->write($this->err, sprintf(
            "%d %s:\n- %s\n",
            count($problems),
            count($problems) === 1 ? 'problem' : 'problems',
            implode("\n- ", $problems),
        ));

        return 1;
    }

    private function write(mixed $stream, string $text): void
    {
        if (is_resource($stream)) {
            fwrite($stream, $text);
        }
    }
}
