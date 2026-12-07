<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Cli;

use FreeCountry\Account\Accounts;
use FreeCountry\Account\Background;
use FreeCountry\Account\EmailAddress;
use FreeCountry\Account\EmailTokens;
use FreeCountry\Account\InviteCodes;
use FreeCountry\Account\LoginThrottle;
use FreeCountry\Account\PasswordPolicy;
use FreeCountry\Account\Player;
use FreeCountry\Account\PlayerDeletion;
use FreeCountry\Account\RememberResult;
use FreeCountry\Account\RememberTokens;
use FreeCountry\Balance\Balance;
use FreeCountry\Cli\PlayerCommand;
use FreeCountry\Database\Database;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Net\Posts;
use FreeCountry\Support\Logger;
use FreeCountry\Tests\Support\AccountTestCase;

final class PlayerCommandTest extends AccountTestCase
{
    private const IP = '203.0.113.7';

    private string $logPath;

    protected function setUp(): void
    {
        parent::setUp();

        // The command's own log. The account emails in these tests go to a different log.
        $this->logPath = $this->makeTempDirectory() . '/player.log';
    }

    public function testDeletesThePlayerAndEverythingTiedToThemAfterYes(): void
    {
        [$ash, $remember] = $this->busyPlayer('ash@example.com', 'Ash');
        [$bea] = $this->busyPlayer('bea@example.com', 'Bea');
        $ashBefore = $this->footprint($ash);
        $beaBefore = $this->footprint($bea);
        $networkLimits = $this->countRows("SELECT COUNT(*) FROM rate_limits WHERE scope = 'reset-network'");
        $invites = $this->rows('invite_codes');
        foreach ($ashBefore as $table => $count) {
            self::assertGreaterThan(0, $count, 'The test player should have rows in ' . $table);
        }

        [$code, $out, $err] = $this->command(['delete', 'ASH@Example.com'], "yes\n");

        self::assertSame(0, $code, $err);
        self::assertStringContainsString('Found this player:', $out);
        self::assertMatchesRegularExpression('/ID\s+' . $ash->id . '\n/', $out);
        self::assertMatchesRegularExpression('/Name\s+Ash\n/', $out);
        self::assertMatchesRegularExpression('/Email\s+ash@example\.com\n/', $out);
        self::assertMatchesRegularExpression('/Joined\s+2026-12-03 1000 EST\n/', $out, 'Game time, 24-hour clock.');
        self::assertMatchesRegularExpression('/Last login\s+2026-12-03 1005 EST\n/', $out);
        self::assertMatchesRegularExpression('/Email confirmed\s+yes\n/', $out);
        self::assertMatchesRegularExpression('/Admin\s+no\n/', $out);
        self::assertStringContainsString('Type yes to delete this player:', $out);
        self::assertStringContainsString(sprintf('Deleted player %d, Ash.', $ash->id), $out);
        self::assertMatchesRegularExpression('/Login attempts\s+' . $ashBefore['login_attempts'] . '\n/', $out);
        self::assertMatchesRegularExpression('/Rate-limit counts\s+' . $ashBefore['rate_limits'] . '\n/', $out);
        self::assertMatchesRegularExpression('/Gear items\s+2\n/', $out, 'The weapon and armor they started with.');
        self::assertMatchesRegularExpression('/Story\s+1\n/', $out);
        self::assertMatchesRegularExpression('/Story events found\s+6\n/', $out, 'The first two sets.');
        self::assertMatchesRegularExpression('/Board\s+1\n/', $out);
        self::assertMatchesRegularExpression('/Board jobs\s+1\n/', $out, 'The job they finished today.');
        self::assertMatchesRegularExpression('/Boss run\s+1\n/', $out);
        self::assertMatchesRegularExpression('/Radio net seen mark and setting\s+1\n/', $out);
        self::assertMatchesRegularExpression('/Radio net reactions\s+1\n/', $out);
        self::assertMatchesRegularExpression('/Radio net follows\s+1\n/', $out);
        self::assertMatchesRegularExpression('/Radio net posts and replies cleared\s+2\n/', $out);
        self::assertStringContainsString('Invite codes cleared of this account: 1. They stay spent.', $out);

        self::assertSame(array_fill_keys(array_keys($ashBefore), 0), $this->footprint($ash), 'Nothing of Ash is left.');
        self::assertSame($beaBefore, $this->footprint($bea), 'Bea is untouched.');
        self::assertSame(2, $this->countRows("SELECT COUNT(*) FROM net_posts WHERE player_id IS NULL AND status = 'deleted' AND body = ''"), 'Ash\'s post and reply keep their places as the deleted line.');
        self::assertNotNull($this->players()->find($bea->id));
        self::assertSame($networkLimits, $this->countRows("SELECT COUNT(*) FROM rate_limits WHERE scope = 'reset-network'"), 'Counts kept per network stay.');
        self::assertSame($invites, $this->rows('invite_codes'), 'Invite codes are never deleted.');
        self::assertSame(2, $this->countRows('SELECT COUNT(*) FROM invite_codes WHERE used_at IS NOT NULL'), 'The used code stays spent.');
        self::assertSame(RememberResult::INVALID, (new RememberTokens($this->db))->use($remember, $this->now)->status, 'Keep me logged in stops working.');

        $log = (string) file_get_contents($this->logPath);
        self::assertStringContainsString('INFO Player deleted with bin/player', $log);
        self::assertStringContainsString('"player_id":' . $ash->id, $log);
        self::assertStringContainsString('"login_attempts":' . $ashBefore['login_attempts'], $log);
        self::assertStringNotContainsStringIgnoringCase('ash@example.com', $log, 'The log never holds the email address.');
        self::assertStringNotContainsString(hash('sha256', 'ash@example.com'), $log);
    }

    public function testTheEmailAndNameAreFreeAgainAfterDeleting(): void
    {
        $this->busyPlayer('ash@example.com', 'Ash');
        self::assertSame(0, $this->command(['delete', 'ash@example.com'], "yes\n")[0]);

        self::assertSame(Accounts::REGISTERED, $this->register('ash@example.com', 'Ash'));
    }

    public function testAnythingButYesDeletesNothing(): void
    {
        [$ash] = $this->busyPlayer('ash@example.com', 'Ash');
        $before = $this->footprint($ash);

        foreach (["no\n", "y\n", "\n", '', "delete\n"] as $answer) {
            [$code, $out] = $this->command(['delete', 'ash@example.com'], $answer);

            self::assertSame(1, $code, 'Answer: ' . json_encode($answer));
            self::assertStringContainsString('Nothing deleted.', $out);
            self::assertStringNotContainsString('Deleted player', $out);
            self::assertSame($before, $this->footprint($ash));
        }

        self::assertFileDoesNotExist($this->logPath, 'Nothing is logged when nothing is deleted.');
        self::assertSame(0, $this->command(['delete', 'ash@example.com'], "  YES \n")[0], 'Capitals and spaces around yes are fine.');
    }

    public function testAnUnknownEmailDeletesNothing(): void
    {
        $this->busyPlayer('ash@example.com', 'Ash');
        $players = $this->rows('players');

        [$code, $out, $err] = $this->command(['delete', 'nobody@example.com'], "yes\n");

        self::assertSame(1, $code);
        self::assertSame('', $out, 'It never asks.');
        self::assertStringContainsString('No account uses nobody@example.com. Nothing deleted.', $err);
        self::assertSame($players, $this->rows('players'));
    }

    public function testBadArgumentsAreUsageErrors(): void
    {
        self::assertSame(0, $this->command([], '')[0], 'No arguments shows the help.');
        self::assertSame(0, $this->command(['--help'], '')[0]);
        self::assertSame(2, $this->command(['delete'], "yes\n")[0]);
        self::assertSame(2, $this->command(['delete', 'a@example.com', 'b@example.com'], "yes\n")[0]);
        self::assertSame(2, $this->command(['remove', 'a@example.com'], "yes\n")[0]);
    }

    public function testAPlayerWhoChangedOrWentAwayIsNotDeleted(): void
    {
        $ash = $this->makePlayer('ash@example.com', name: 'Ash');
        $deletion = new PlayerDeletion($this->db);

        $this->db->execute('UPDATE players SET email = ?, email_key = ? WHERE id = ?', ['ash2@example.com', 'ash2@example.com', $ash->id]);
        self::assertNull($deletion->delete($ash), 'The email changed after the player was found.');
        self::assertNotNull($this->players()->find($ash->id));

        $this->db->execute('UPDATE players SET email = ?, email_key = ? WHERE id = ?', ['ash@example.com', 'ash@example.com', $ash->id]);
        self::assertNotNull($deletion->delete($ash));
        self::assertNull($deletion->delete($ash), 'A second delete finds nothing.');
    }

    /**
     * A player who signed up with an invite, confirmed, failed a login, logged in, asked for a
     * reset, ticked keep me logged in, was sent a fresh link, was named in a second sign-up and
     * has a game day, with their starting gear, a story, a board, a boss run, and a post on the net
     * with a reply, a reaction and a seen mark, and a follow.
     *
     * @return array{Player, string} The player and their remember-me cookie value.
     */
    private function busyPlayer(string $email, string $name): array
    {
        $accounts = $this->accounts();
        self::assertSame(Accounts::REGISTERED, $this->register($email, $name));
        self::assertNotNull($accounts->verify($this->tokenFromEmail('/verify'), $this->now));
        $accounts->attemptLogin($email, 'not the password at all', self::IP, $this->now);
        $accounts->attemptLogin($email, self::PASSWORD, self::IP, $this->now);
        self::assertTrue($accounts->requestReset($email, self::IP, $this->now));
        self::assertSame(Accounts::EMAIL_TAKEN, $this->register($email, $name . 'Two'));

        $player = $this->players()->findByEmail($email);
        self::assertNotNull($player);
        $this->players()->recordLogin($player->id, self::IP, $this->now->modify('+5 minutes'));
        EmailTokens::verification($this->db)->issue($player->id, $this->now);
        $states = new PlayerStates($this->db, $this->clock, Balance::load(self::ROOT . '/config/balance.php'), Catalog::load(self::ROOT . '/config'));
        $states->current($player->id, $this->now);
        $this->stories()->setStep($player->id, 1, 2, $this->now);
        $boards = $this->boards($states);
        $boards->finishJob($player->id, $boards->current($player->id, $states->current($player->id, $this->now)->gameDay)->jobs[0], $this->now);
        // A run on its first card, as starting one leaves it.
        $this->db->execute(
            "INSERT INTO player_runs (player_id, run_id, serial, status, step, started_at, updated_at) VALUES (?, 'bakalar', 1, 'open', 0, ?, ?)",
            [$player->id, '2026-12-03 15:00:00', '2026-12-03 15:00:00'],
        );

        $posts = new Posts($this->db);
        $cy = $this->players()->findByEmail('cy@example.com') ?? $this->makePlayer('cy@example.com', name: 'Cy');
        $post = $posts->insert($player->id, null, null, 'A post.', bin2hex(random_bytes(16)), $this->now);
        $reply = $posts->insert($player->id, $post, $player->id, 'A reply.', bin2hex(random_bytes(16)), $this->now);
        $posts->setReaction($post, $player->id, 'ack', $this->now);
        $posts->setFollow($player->id, $cy->id, true, $this->now);
        $posts->markSeen($player->id, $reply, $this->now);

        return [$player, (new RememberTokens($this->db))->issue($player->id, $this->now)];
    }

    private function register(string $email, string $name): string
    {
        $id = $this->db->fetchValue('SELECT id FROM invite_codes WHERE code_hash = ?', [InviteCodes::hash($this->invite())]);
        self::assertIsInt($id);

        return $this->accounts()->register($id, $email, PasswordPolicy::hash(self::PASSWORD), $name, 4, 2001, Background::Nurse, $this->now);
    }

    /**
     * How many rows each table holds for this player.
     *
     * @return array<string, int>
     */
    private function footprint(Player $player): array
    {
        $counts = ['players' => $this->countRows('SELECT COUNT(*) FROM players WHERE id = ?', [$player->id])];
        foreach (['verification_tokens', 'used_verification_tokens', 'password_reset_tokens', 'remember_tokens', 'player_state', 'player_gear', 'player_story', 'player_story_events', 'player_board', 'player_bounties', 'player_runs'] as $table) {
            $counts[$table] = $this->countRows('SELECT COUNT(*) FROM ' . $table . ' WHERE player_id = ?', [$player->id]);
        }
        $counts['login_attempts'] = $this->countRows('SELECT COUNT(*) FROM login_attempts WHERE email_hash = ?', [LoginThrottle::emailHash($player->email)]);
        $counts['rate_limits'] = $this->countRows(
            'SELECT COUNT(*) FROM rate_limits WHERE scope IN (?, ?, ?) AND subject_hash = ?',
            [...Accounts::EMAIL_LIMIT_SCOPES, hash('sha256', EmailAddress::key($player->email))],
        );
        $counts['invite_codes'] = $this->countRows('SELECT COUNT(*) FROM invite_codes WHERE used_by = ?', [$player->id]);
        foreach (['player_net', 'net_reactions', 'net_posts'] as $table) {
            $counts[$table] = $this->countRows('SELECT COUNT(*) FROM ' . $table . ' WHERE player_id = ?', [$player->id]);
        }
        $counts['net_follows'] = $this->countRows('SELECT COUNT(*) FROM net_follows WHERE follower_id = ? OR followed_id = ?', [$player->id, $player->id]);

        return $counts;
    }

    /**
     * @param list<bool|float|int|string|null> $params
     */
    private function countRows(string $sql, array $params = []): int
    {
        $count = $this->db->fetchValue($sql, $params);
        self::assertIsInt($count);

        return $count;
    }

    /**
     * @param list<string> $args
     * @return array{int, string, string}
     */
    private function command(array $args, string $input): array
    {
        $in = fopen('php://memory', 'w+');
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        self::assertIsResource($in);
        self::assertIsResource($out);
        self::assertIsResource($err);
        fwrite($in, $input);
        rewind($in);

        $code = (new PlayerCommand(
            (string) realpath(self::ROOT),
            $in,
            $out,
            $err,
            fn (): Database => $this->db,
            new Logger($this->logPath),
            $this->clock,
        ))->run($args);

        rewind($out);
        rewind($err);

        return [$code, (string) stream_get_contents($out), (string) stream_get_contents($err)];
    }
}
