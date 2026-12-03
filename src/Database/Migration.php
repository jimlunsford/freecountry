<?php

declare(strict_types=1);

namespace FreeCountry\Database;

/**
 * One numbered SQL file in migrations/, such as 0001_create_schema_migrations.sql.
 */
final class Migration
{
    /** Four digits, an underscore, then lowercase words joined by underscores. */
    public const FILENAME = '/\A(\d{4})_[a-z0-9]+(?:_[a-z0-9]+)*\.sql\z/';

    private function __construct(
        public readonly string $name,
        public readonly int $number,
        public readonly string $path,
    ) {
    }

    public static function fromPath(string $path): self
    {
        $file = basename($path);
        if (preg_match(self::FILENAME, $file, $match) !== 1) {
            throw new MigrationException(sprintf(
                'Bad migration file name "%s". Use four digits, an underscore and lowercase words, '
                . 'like 0002_create_players.sql.',
                $file,
            ));
        }

        return new self(substr($file, 0, -4), (int) $match[1], $path);
    }

    public function sql(): string
    {
        $sql = file_get_contents($this->path);
        if ($sql === false) {
            throw new MigrationException(sprintf('Could not read %s.', $this->path));
        }

        return $sql;
    }

    /**
     * SHA-256 of the file, stored when it runs. A later mismatch means someone edited it.
     */
    public function checksum(): string
    {
        return hash('sha256', $this->sql());
    }

    /**
     * Split the file into single statements.
     *
     * Rule: end every statement with a semicolon at the end of a line.
     * Comment-only chunks are skipped.
     *
     * @return list<string>
     */
    public function statements(): array
    {
        return self::split($this->sql());
    }

    /**
     * @return list<string>
     */
    public static function split(string $sql): array
    {
        $statements = [];
        $chunks = preg_split('/;[ \t]*(?:\r?\n|\z)/', $sql);

        foreach ($chunks === false ? [] : $chunks as $chunk) {
            $withoutComments = preg_replace(['#/\*.*?\*/#s', '/^\s*(?:--|\#).*$/m'], '', $chunk);
            if (trim((string) $withoutComments) !== '') {
                $statements[] = trim($chunk);
            }
        }

        return $statements;
    }
}
