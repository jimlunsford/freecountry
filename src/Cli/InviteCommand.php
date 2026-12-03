<?php

declare(strict_types=1);

namespace FreeCountry\Cli;

use FreeCountry\Account\InviteCodes;
use FreeCountry\Account\Rules;
use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Database\Database;
use FreeCountry\Support\Time;

/**
 * bin/invite: make invite codes and list them.
 *
 * Codes are printed once, when they are made. Only their hashes are stored, so a lost code
 * can't be shown again; make a new one.
 */
final class InviteCommand
{
    private const HELP = <<<'TEXT'
        Usage:
          bin/invite create [COUNT] [--note TEXT]   Make COUNT codes (1 to 100, default 1).
          bin/invite list                           List every code with its status.

        Each code works once and expires 30 days after it is made.
        The note says who a code is for. It shows in the list.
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
        private readonly ?GameClock $clock = null,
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
            $this->write($this->out, self::HELP);

            return 0;
        }

        try {
            return match ($command) {
                'create' => $this->create(array_slice($args, 1)),
                'list' => count($args) === 1 ? $this->list() : $this->usage('"list" takes no options.'),
                default => $this->usage(sprintf('Unknown command: %s', $command)),
            };
        } catch (\InvalidArgumentException $exception) {
            return $this->usage($exception->getMessage());
        } catch (\Throwable $exception) {
            $this->write($this->err, 'Error: ' . $exception->getMessage() . "\n");

            return 1;
        }
    }

    /**
     * @param list<string> $args
     */
    private function create(array $args): int
    {
        $count = 1;
        $note = '';
        $countSeen = false;

        for ($i = 0; $i < count($args); $i++) {
            $arg = $args[$i];
            if ($arg === '--note') {
                $note = $args[++$i] ?? throw new \InvalidArgumentException('--note needs text after it.');
            } elseif (str_starts_with($arg, '--note=')) {
                $note = substr($arg, 7);
            } elseif (!$countSeen && ctype_digit($arg)) {
                $count = (int) $arg;
                $countSeen = true;
            } else {
                throw new \InvalidArgumentException(sprintf('Unknown option: %s', $arg));
            }
        }

        $clock = $this->clock();
        $now = $clock->now();
        $codes = (new InviteCodes($this->db()))->create($count, $note, $now);
        $expires = Time::plus($now, Rules::INVITE_LIFETIME_SECONDS);

        $this->write($this->out, sprintf(
            "%s, each good once until %s:\n\n",
            $count === 1 ? 'One new invite code' : $count . ' new invite codes',
            $this->moment($clock, $expires),
        ));
        foreach ($codes as $code) {
            $this->write($this->out, '  ' . $code . "\n");
        }
        $this->write($this->out, "\nCopy them now. They can't be shown again.\n");

        return 0;
    }

    private function list(): int
    {
        $clock = $this->clock();
        $codes = (new InviteCodes($this->db()))->all($clock->now());

        if ($codes === []) {
            $this->write($this->out, "No invite codes yet. Make one with: bin/invite create\n");

            return 0;
        }

        $rows = [['CODE', 'STATUS', 'MADE', 'EXPIRES', 'USED BY', 'NOTE']];
        foreach ($codes as $code) {
            $rows[] = [
                $code['hint'] . '-...',
                strtoupper($code['status']),
                $this->moment($clock, $code['created_at']),
                $this->moment($clock, $code['expires_at']),
                $code['used_by'] ?? ($code['used_at'] !== null ? '(account deleted)' : ''),
                $code['note'],
            ];
        }

        $widths = [];
        foreach ($rows as $row) {
            foreach ($row as $column => $cell) {
                $widths[$column] = max($widths[$column] ?? 0, mb_strlen($cell, 'UTF-8'));
            }
        }

        foreach ($rows as $row) {
            $cells = [];
            foreach ($row as $column => $cell) {
                $cells[] = $cell . str_repeat(' ', $widths[$column] - mb_strlen($cell, 'UTF-8'));
            }
            $this->write($this->out, rtrim(implode('  ', $cells)) . "\n");
        }

        return 0;
    }

    private function usage(string $problem): int
    {
        $this->write($this->err, $problem . "\n\n" . self::HELP);

        return 2;
    }

    private function db(): Database
    {
        if ($this->database !== null) {
            return ($this->database)();
        }

        return Database::fromConfig((new ConfigLoader($this->projectRoot))->fromEnvironment());
    }

    private function clock(): GameClock
    {
        return $this->clock ?? GameClock::fromBalance(Balance::load($this->projectRoot . '/config/balance.php'));
    }

    /**
     * Game time, 24-hour clock: "2027-01-02 0400 EST".
     */
    private function moment(GameClock $clock, \DateTimeInterface $moment): string
    {
        $local = \DateTimeImmutable::createFromInterface($moment)->setTimezone($clock->zone());

        return $local->format('Y-m-d') . ' ' . $clock->time($local) . ' ' . $clock->zoneLabel($local);
    }

    /**
     * @param resource $stream
     */
    private function write(mixed $stream, string $text): void
    {
        fwrite($stream, $text);
    }
}
