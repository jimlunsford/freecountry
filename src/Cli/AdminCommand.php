<?php

declare(strict_types=1);

namespace FreeCountry\Cli;

use FreeCountry\Account\Players;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Database\Database;

/**
 * bin/admin: mark an account as an admin, or take that away.
 *
 * Admins have no extra screens yet. The flag is there for the tools that come later.
 */
final class AdminCommand
{
    private const HELP = <<<'TEXT'
        Usage:
          bin/admin grant EMAIL    Make the account with this email an admin.
          bin/admin revoke EMAIL   Take admin away from the account.

        Capitals in the email don't matter.
        The config file comes from the FREECOUNTRY_CONFIG environment variable.

        TEXT;

    /**
     * @param resource $out
     * @param resource $err
     * @param (\Closure(): Database)|null $database Tests pass their own database.
     */
    public function __construct(
        private readonly string $projectRoot,
        private readonly mixed $out,
        private readonly mixed $err,
        private readonly ?\Closure $database = null,
    ) {
    }

    /**
     * @param list<string> $args Arguments after the script name.
     * @return int Exit code: 0 for success, 1 for failure, 2 for bad arguments.
     */
    public function run(array $args): int
    {
        $command = $args[0] ?? '--help';
        if (in_array($command, ['--help', '-h', 'help'], true)) {
            fwrite($this->out, self::HELP);

            return 0;
        }

        if (!in_array($command, ['grant', 'revoke'], true) || count($args) !== 2) {
            fwrite($this->err, "Give grant or revoke, then one email address.\n\n" . self::HELP);

            return 2;
        }

        $email = $args[1];
        $grant = $command === 'grant';

        try {
            if (!(new Players($this->db()))->setAdmin($email, $grant)) {
                fwrite($this->err, sprintf("No account uses %s. Nothing changed.\n", $email));

                return 1;
            }
        } catch (\Throwable $exception) {
            fwrite($this->err, 'Error: ' . $exception->getMessage() . "\n");

            return 1;
        }

        fwrite($this->out, sprintf($grant ? "%s is now an admin.\n" : "%s is no longer an admin.\n", $email));

        return 0;
    }

    private function db(): Database
    {
        if ($this->database !== null) {
            return ($this->database)();
        }

        return Database::fromConfig((new ConfigLoader($this->projectRoot))->fromEnvironment());
    }
}
