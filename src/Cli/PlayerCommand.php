<?php

declare(strict_types=1);

namespace FreeCountry\Cli;

use FreeCountry\Account\PlayerDeletion;
use FreeCountry\Account\Players;
use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use FreeCountry\Config\Config;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Support\Logger;

/**
 * bin/player: delete a player and everything tied to them.
 *
 * It shows the player it found and deletes only after someone types "yes". The log records the
 * player's id and what was removed, never the email address.
 */
final class PlayerCommand
{
    private const HELP = <<<'TEXT'
        Usage:
          bin/player delete EMAIL   Delete the player with this email, and everything tied to them.

        It shows the player it found and asks you to type yes before it deletes anything.
        Deleting removes the player, their email links and remember-me tokens, their game state,
        their login attempts and their rate-limit counts, all at once. It can't be undone.
        The invite code they used stays spent.
        Capitals in the email don't matter.
        The config file comes from the FREECOUNTRY_CONFIG environment variable.

        TEXT;

    private ?Config $config = null;

    /**
     * @param resource $in Where the answer to "type yes" comes from.
     * @param resource $out
     * @param resource $err
     * @param (\Closure(): Database)|null $database Tests pass their own database.
     * @param Logger|null $logger Tests pass their own log.
     */
    public function __construct(
        private readonly string $projectRoot,
        private readonly mixed $in,
        private readonly mixed $out,
        private readonly mixed $err,
        private readonly ?\Closure $database = null,
        private readonly ?Logger $logger = null,
        private readonly ?GameClock $clock = null,
    ) {
    }

    /**
     * @param list<string> $args Arguments after the script name.
     * @return int Exit code: 0 for success, 1 for failure or no, 2 for bad arguments.
     */
    public function run(array $args): int
    {
        $command = $args[0] ?? '--help';
        if (in_array($command, ['--help', '-h', 'help'], true)) {
            fwrite($this->out, self::HELP);

            return 0;
        }

        if ($command !== 'delete' || count($args) !== 2) {
            fwrite($this->err, "Give delete, then one email address.\n\n" . self::HELP);

            return 2;
        }

        try {
            return $this->delete($args[1]);
        } catch (\Throwable $exception) {
            fwrite($this->err, 'Error: ' . $exception->getMessage() . "\nNothing deleted.\n");

            return 1;
        }
    }

    private function delete(string $email): int
    {
        $db = $this->db();
        $player = (new Players($db))->findByEmail($email);
        if ($player === null) {
            fwrite($this->err, sprintf("No account uses %s. Nothing deleted.\n", $email));

            return 1;
        }

        $times = $db->fetchOne('SELECT created_at, last_login_at FROM players WHERE id = ?', [$player->id]) ?? [];
        $lastLogin = $times === [] ? null : Row::nullableTime($times, 'last_login_at');
        $clock = $this->clock();

        fwrite($this->out, "Found this player:\n" . $this->table([
            'ID' => (string) $player->id,
            'Name' => $player->name,
            'Email' => $player->email,
            'Joined' => $times === [] ? 'unknown' : $this->moment($clock, Row::time($times, 'created_at')),
            'Last login' => $lastLogin === null ? 'never' : $this->moment($clock, $lastLogin),
            'Email confirmed' => $player->emailVerified ? 'yes' : 'no',
            'Admin' => $player->isAdmin ? 'yes' : 'no',
        ]));
        fwrite($this->out, "\nThis deletes the player and everything tied to them. It can't be undone.\n");
        fwrite($this->out, 'Type yes to delete this player: ');

        $answer = fgets($this->in);
        if (!is_string($answer) || strtolower(trim($answer)) !== 'yes') {
            fwrite($this->out, "\nNothing deleted.\n");

            return 1;
        }

        $removed = (new PlayerDeletion($db))->delete($player);
        if ($removed === null) {
            fwrite($this->err, "The player changed or was deleted while you answered. Nothing deleted.\n");

            return 1;
        }

        $this->logger()->info('Player deleted with bin/player', ['player_id' => $player->id, 'removed' => $removed]);

        fwrite($this->out, sprintf("\nDeleted player %d, %s.\n", $player->id, $player->name));
        fwrite($this->out, "Removed:\n" . $this->table([
            'Player' => (string) $removed['players'],
            'Verification links' => (string) $removed['verification_tokens'],
            'Used verification links' => (string) $removed['used_verification_tokens'],
            'Reset links' => (string) $removed['password_reset_tokens'],
            'Remember-me tokens' => (string) $removed['remember_tokens'],
            'Game state' => (string) $removed['player_state'],
            'Patrol' => (string) $removed['patrols'],
            'Gear items' => (string) $removed['player_gear'],
            'Story' => (string) $removed['player_story'],
            'Story events found' => (string) $removed['player_story_events'],
            'Board' => (string) $removed['player_board'],
            'Board jobs' => (string) $removed['player_bounties'],
            'Boss run' => (string) $removed['player_runs'],
            'Radio net seen mark and setting' => (string) $removed['player_net'],
            'Radio net reactions' => (string) $removed['net_reactions'],
            'Radio net follows' => (string) $removed['net_follows'],
            'Radio net posts and replies cleared' => (string) $removed['net_posts'],
            'Login attempts' => (string) $removed['login_attempts'],
            'Rate-limit counts' => (string) $removed['rate_limits'],
        ]));
        fwrite($this->out, sprintf("Invite codes cleared of this account: %d. They stay spent.\n", $removed['invite_codes']));
        fwrite($this->out, "Logged without the email address.\n");

        return 0;
    }

    /**
     * Two columns, labels padded to line up.
     *
     * @param non-empty-array<string, string> $rows
     */
    private function table(array $rows): string
    {
        $width = max(array_map('strlen', array_keys($rows)));
        $text = '';
        foreach ($rows as $label => $value) {
            $text .= '  ' . str_pad($label, $width) . '  ' . $value . "\n";
        }

        return $text;
    }

    /**
     * Game time, 24-hour clock: "2026-12-03 1000 EST".
     */
    private function moment(GameClock $clock, \DateTimeInterface $moment): string
    {
        $local = \DateTimeImmutable::createFromInterface($moment)->setTimezone($clock->zone());

        return $local->format('Y-m-d') . ' ' . $clock->time($local) . ' ' . $clock->zoneLabel($local);
    }

    private function db(): Database
    {
        if ($this->database !== null) {
            return ($this->database)();
        }

        return Database::fromConfig($this->config());
    }

    private function logger(): Logger
    {
        return $this->logger ?? new Logger($this->config()->string('log.path'));
    }

    private function clock(): GameClock
    {
        return $this->clock ?? GameClock::fromBalance(Balance::load($this->projectRoot . '/config/balance.php'));
    }

    private function config(): Config
    {
        return $this->config ??= (new ConfigLoader($this->projectRoot))->fromEnvironment();
    }
}
