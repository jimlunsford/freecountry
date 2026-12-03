<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Cli;

use FreeCountry\Account\InviteCodes;
use FreeCountry\Cli\AdminCommand;
use FreeCountry\Cli\InviteCommand;
use FreeCountry\Database\Database;
use FreeCountry\Tests\Support\AccountTestCase;

final class AccountCommandsTest extends AccountTestCase
{
    public function testCreatesOneCodeByDefaultAndPrintsItOnce(): void
    {
        [$code, $out, $err] = $this->inviteCommand(['create']);

        self::assertSame(0, $code, $err);
        self::assertStringContainsString('One new invite code, each good once until 2027-01-02 1000 EST', $out);
        self::assertSame(1, preg_match_all('/\b[0-9A-Z]{4}-[0-9A-Z]{4}-[0-9A-Z]{4}\b/', $out));
        self::assertStringContainsString('Copy them now.', $out);
        self::assertSame(1, $this->rows('invite_codes'));
    }

    public function testCreatesSeveralWithANote(): void
    {
        [$code, $out] = $this->inviteCommand(['create', '3', '--note', 'Playtest crew']);

        self::assertSame(0, $code);
        self::assertSame(3, preg_match_all('/\b[0-9A-Z]{4}-[0-9A-Z]{4}-[0-9A-Z]{4}\b/', $out));
        self::assertSame(3, $this->db->fetchValue('SELECT COUNT(*) FROM invite_codes WHERE note = ?', ['Playtest crew']));
    }

    public function testListsCodesWithTheirStatusButNeverTheWholeCode(): void
    {
        [, $out] = $this->inviteCommand(['create', '--note=For Bea']);
        self::assertSame(1, preg_match('/\b([0-9A-Z]{4})-([0-9A-Z]{4}-[0-9A-Z]{4})\b/', $out, $match));
        $player = $this->makePlayer('bea@example.com', name: 'Bea');
        $invites = new InviteCodes($this->db);
        $id = $invites->check($match[0], $this->now)['id'];
        self::assertNotNull($id);
        $invites->spend($id, $player->id, $this->now);
        $this->inviteCommand(['create']);

        [$code, $list] = $this->inviteCommand(['list']);

        self::assertSame(0, $code);
        self::assertStringContainsString('CODE', $list);
        self::assertStringContainsString($match[1] . '-...', $list);
        self::assertStringNotContainsString($match[2], $list, 'Only the first four characters show.');
        self::assertStringContainsString('USED', $list);
        self::assertStringContainsString('UNUSED', $list);
        self::assertStringContainsString('Bea', $list);
        self::assertStringContainsString('For Bea', $list);
        self::assertStringContainsString('2026-12-03 1000 EST', $list, 'Game time, 24-hour clock.');
    }

    public function testBadInviteArgumentsAreUsageErrors(): void
    {
        self::assertSame(2, $this->inviteCommand(['create', '0'])[0]);
        self::assertSame(2, $this->inviteCommand(['create', '101'])[0]);
        self::assertSame(2, $this->inviteCommand(['create', '--note'])[0]);
        self::assertSame(2, $this->inviteCommand(['create', 'lots'])[0]);
        self::assertSame(2, $this->inviteCommand(['delete'])[0]);
        self::assertSame(0, $this->inviteCommand(['--help'])[0]);
        self::assertSame(0, $this->rows('invite_codes'));
    }

    public function testGrantsAndRevokesAdmin(): void
    {
        $this->makePlayer('ash@example.com');

        [$code, $out] = $this->adminCommand(['grant', 'ASH@example.com']);
        self::assertSame(0, $code);
        self::assertStringContainsString('is now an admin', $out);
        self::assertTrue((bool) $this->players()->findByEmail('ash@example.com')?->isAdmin);

        [$code, $out] = $this->adminCommand(['revoke', 'ash@example.com']);
        self::assertSame(0, $code);
        self::assertStringContainsString('is no longer an admin', $out);
        self::assertFalse((bool) $this->players()->findByEmail('ash@example.com')?->isAdmin);
    }

    public function testAdminNeedsAnExistingAccount(): void
    {
        [$code, , $err] = $this->adminCommand(['grant', 'nobody@example.com']);

        self::assertSame(1, $code);
        self::assertStringContainsString('No account uses nobody@example.com. Nothing changed.', $err);
        self::assertSame(2, $this->adminCommand(['grant'])[0]);
        self::assertSame(2, $this->adminCommand(['promote', 'ash@example.com'])[0]);
    }

    /**
     * @param list<string> $args
     * @return array{int, string, string}
     */
    private function inviteCommand(array $args): array
    {
        return $this->capture(fn ($out, $err): int => (new InviteCommand(
            (string) realpath(self::ROOT),
            $out,
            $err,
            fn (): Database => $this->db,
            $this->clock,
        ))->run($args));
    }

    /**
     * @param list<string> $args
     * @return array{int, string, string}
     */
    private function adminCommand(array $args): array
    {
        return $this->capture(fn ($out, $err): int => (new AdminCommand(
            (string) realpath(self::ROOT),
            $out,
            $err,
            fn (): Database => $this->db,
        ))->run($args));
    }

    /**
     * @param \Closure(resource, resource): int $command
     * @return array{int, string, string}
     */
    private function capture(\Closure $command): array
    {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        self::assertIsResource($out);
        self::assertIsResource($err);

        $code = $command($out, $err);
        rewind($out);
        rewind($err);

        return [$code, (string) stream_get_contents($out), (string) stream_get_contents($err)];
    }
}
