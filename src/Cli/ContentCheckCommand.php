<?php

declare(strict_types=1);

namespace FreeCountry\Cli;

use FreeCountry\Balance\Balance;
use FreeCountry\Content\ContentContract;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\CatalogException;
use FreeCountry\Net\NetRules;
use FreeCountry\Support\SettingsException;

/**
 * bin/content-check: check a content folder before it goes live.
 *
 * First the format (docs/content-format.md), then what the game reads: every file and line list
 * it needs, and events that match the game logic in config/events.php (ContentContract). Last, the
 * board's lines against the counts in config/balance.php, and the radio net's lines against its
 * numbers there.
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
                $catalog = Catalog::load($this->projectRoot . '/config');
                $problems = ContentContract::problems($loader, $catalog);
                $balance = Balance::load($this->projectRoot . '/config/balance.php');
                if ($problems === [] && $catalog->story()->bounties !== []) {
                    $problems = ContentContract::boardProblems($loader, BoardRules::fromBalance($balance, $catalog->story()));
                }
                if ($problems === [] && !$catalog->net()->isEmpty()) {
                    $problems = ContentContract::netNumberProblems($loader, NetRules::fromBalance($balance));
                }
            } catch (CatalogException | SettingsException $exception) {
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
