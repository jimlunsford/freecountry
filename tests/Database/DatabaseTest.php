<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database;

use FreeCountry\Tests\Support\DatabaseTestCase;

final class DatabaseTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->db->run('CREATE TABLE notes (id INT AUTO_INCREMENT PRIMARY KEY, body VARCHAR(20) NOT NULL, score INT NULL)');
    }

    public function testPreparesForRealInsteadOfEmulating(): void
    {
        // pdo_mysql reports the setting as 0 or false, depending on the PHP version.
        self::assertContains($this->db->pdo()->getAttribute(\PDO::ATTR_EMULATE_PREPARES), [0, false]);
    }

    public function testBoundValuesAreNeverPartOfTheSql(): void
    {
        $nasty = "x'); DROP TABLE notes; --";
        $this->db->execute('INSERT INTO notes (body) VALUES (?)', [substr($nasty, 0, 20)]);

        self::assertSame(substr($nasty, 0, 20), $this->db->fetchValue('SELECT body FROM notes'));
        self::assertSame(1, $this->db->fetchValue('SELECT COUNT(*) FROM notes'));
    }

    public function testNamedParametersWork(): void
    {
        $this->db->execute('INSERT INTO notes (body, score) VALUES (:body, :score)', ['body' => 'named', 'score' => 7]);

        self::assertSame(['body' => 'named', 'score' => 7], $this->db->fetchOne('SELECT body, score FROM notes'));
    }

    public function testNumbersComeBackAsNumbersAndNullAsNull(): void
    {
        $this->db->execute('INSERT INTO notes (body, score) VALUES (?, ?)', ['a', null]);
        $this->db->execute('INSERT INTO notes (body, score) VALUES (?, ?)', ['b', 12]);

        self::assertSame(
            [['body' => 'a', 'score' => null], ['body' => 'b', 'score' => 12]],
            $this->db->fetchAll('SELECT body, score FROM notes ORDER BY id'),
        );
    }

    public function testBoundIntegersWorkInLimit(): void
    {
        foreach (['a', 'b', 'c'] as $body) {
            $this->db->execute('INSERT INTO notes (body) VALUES (?)', [$body]);
        }

        self::assertCount(2, $this->db->fetchAll('SELECT body FROM notes ORDER BY id LIMIT ?', [2]));
    }

    public function testInsertIdAndAffectedRows(): void
    {
        $this->db->execute('INSERT INTO notes (body) VALUES (?)', ['first']);
        $id = $this->db->lastInsertId();

        self::assertSame(1, $this->db->execute('UPDATE notes SET score = ? WHERE id = ?', [5, $id]));
        self::assertNull($this->db->fetchOne('SELECT * FROM notes WHERE id = ?', [$id + 100]));
    }

    public function testTheSessionClockIsUtc(): void
    {
        self::assertSame('+00:00', $this->db->fetchValue('SELECT @@session.time_zone'));
    }

    public function testStrictModeRefusesBadData(): void
    {
        $this->expectException(\PDOException::class);

        $this->db->execute('INSERT INTO notes (body) VALUES (?)', [str_repeat('x', 21)]);
    }

    public function testATransactionRollsBackWhenWorkFails(): void
    {
        $caught = null;
        try {
            $this->db->transaction(static function ($db): void {
                $db->execute('INSERT INTO notes (body) VALUES (?)', ['kept?']);
                throw new \RuntimeException('Something went wrong.');
            });
        } catch (\RuntimeException $exception) {
            $caught = $exception->getMessage();
        }

        self::assertSame('Something went wrong.', $caught, 'The exception reaches the caller.');
        self::assertSame(0, $this->db->fetchValue('SELECT COUNT(*) FROM notes'));
    }

    public function testATransactionCommitsAndReturnsTheResult(): void
    {
        $id = $this->db->transaction(static function ($db): int {
            $db->execute('INSERT INTO notes (body) VALUES (?)', ['kept']);

            return $db->lastInsertId();
        });

        self::assertSame('kept', $this->db->fetchValue('SELECT body FROM notes WHERE id = ?', [$id]));
    }

    public function testDebugOutputHidesThePassword(): void
    {
        ob_start();
        var_dump($this->db);
        $dump = (string) ob_get_clean();

        self::assertStringContainsString('(hidden)', $dump);
        $password = self::settings()['password'];
        if ($password !== '') {
            self::assertStringNotContainsString($password, $dump);
        }
    }
}
