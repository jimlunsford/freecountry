<?php

declare(strict_types=1);

namespace FreeCountry\Cli;

use FreeCountry\Config\ConfigLoader;
use FreeCountry\Database\Database;
use FreeCountry\Database\Migration;
use FreeCountry\Database\Migrator;

/**
 * bin/migrate: apply pending database migrations, or show their status.
 *
 * Reads the database settings from the config file named by FREECOUNTRY_CONFIG.
 */
final class MigrateCommand
{
    private const HELP = <<<'TEXT'
        Usage: bin/migrate [--status]

        Applies every pending migration in migrations/, in number order.

          --status   List applied, pending and edited migrations. Changes nothing.
          --help     Show this help.

        The config file comes from the FREECOUNTRY_CONFIG environment variable.
        Back up the database before migrating a live site. Migrations only go forward.

        TEXT;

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
     * @param list<string> $args Arguments after the script name.
     * @return int Exit code: 0 for success, 1 for failure, 2 for bad arguments.
     */
    public function run(array $args): int
    {
        $status = false;
        foreach ($args as $arg) {
            if ($arg === '--help' || $arg === '-h') {
                $this->write($this->out, self::HELP);

                return 0;
            }
            if ($arg !== '--status') {
                $this->write($this->err, sprintf("Unknown option: %s\n\n%s", $arg, self::HELP));

                return 2;
            }
            $status = true;
        }

        try {
            $config = (new ConfigLoader($this->projectRoot))->fromEnvironment();
            $migrator = new Migrator(Database::fromConfig($config), $this->projectRoot . '/migrations');

            return $status ? $this->status($migrator) : $this->migrate($migrator);
        } catch (\Throwable $exception) {
            $this->write($this->err, 'Error: ' . $exception->getMessage() . "\n");

            return 1;
        }
    }

    private function migrate(Migrator $migrator): int
    {
        $applied = $migrator->migrate(function (Migration $migration): void {
            $this->write($this->out, sprintf("Applying %s\n", $migration->name));
        });

        $this->write($this->out, match (count($applied)) {
            0 => "Nothing to do. The database is up to date.\n",
            1 => "Done. 1 migration applied.\n",
            default => sprintf("Done. %d migrations applied.\n", count($applied)),
        });

        foreach ($migrator->changed() as $name) {
            $this->write($this->err, sprintf("Warning: %s was edited after it ran. Add a new migration instead.\n", $name));
        }

        return 0;
    }

    private function status(Migrator $migrator): int
    {
        $applied = $migrator->applied();
        $changed = array_flip($migrator->changed());

        foreach ($migrator->available() as $migration) {
            $label = match (true) {
                isset($changed[$migration->name]) => 'Edited ',
                isset($applied[$migration->name]) => 'Applied',
                default => 'Pending',
            };
            $this->write($this->out, sprintf("%s  %s\n", $label, $migration->name));
        }

        $pending = count($migrator->pending());
        $this->write($this->out, sprintf("\n%d applied, %d pending.\n", count($applied), $pending));
        if ($changed !== []) {
            $this->write($this->out, "Edited means the file changed after it ran. Add a new migration instead.\n");
        }

        return 0;
    }

    private function write(mixed $stream, string $text): void
    {
        if (is_resource($stream)) {
            fwrite($stream, $text);
        }
    }
}
