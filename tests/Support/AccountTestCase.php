<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Support;

use FreeCountry\Account\Accounts;
use FreeCountry\Account\Background;
use FreeCountry\Account\EmailTokens;
use FreeCountry\Account\InviteCodes;
use FreeCountry\Account\LoginThrottle;
use FreeCountry\Account\PasswordPolicy;
use FreeCountry\Account\Player;
use FreeCountry\Account\Players;
use FreeCountry\Account\RateLimiter;
use FreeCountry\Account\RememberTokens;
use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use FreeCountry\Database\Migrator;
use FreeCountry\Design\Palette;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Story\Stories;
use FreeCountry\Game\Story\StoryRules;
use FreeCountry\Mail\AccountEmails;
use FreeCountry\Mail\LogMailer;
use FreeCountry\Mail\Outbox;
use FreeCountry\Security\Csrf;
use FreeCountry\Support\Logger;
use FreeCountry\View\Art;
use FreeCountry\View\Assets;
use FreeCountry\View\View;

/**
 * Base for account tests: a migrated, empty test database, a clock the test moves by hand, and
 * emails written to a log (mail.transport "log"), read back with sentEmails().
 */
abstract class AccountTestCase extends DatabaseTestCase
{
    use TempDirectory;

    protected const ROOT = __DIR__ . '/../..';

    protected const PASSWORD = 'trombone ladder sunrise';

    protected \DateTimeImmutable $now;

    protected GameClock $clock;

    protected Logger $logger;

    protected Outbox $outbox;

    protected function setUp(): void
    {
        parent::setUp();

        (new Migrator($this->db, self::ROOT . '/migrations'))->migrate();
        $this->now = new \DateTimeImmutable('2026-12-03 15:00:00', new \DateTimeZone('UTC'));
        $this->clock = GameClock::fromBalance(
            Balance::load(self::ROOT . '/config/balance.php'),
            fn (): \DateTimeImmutable => $this->now,
        );
        $this->logger = new Logger($this->makeTempDirectory() . '/logs/freecountry.log');
        $this->outbox = new Outbox(new LogMailer($this->logger), $this->logger);
    }

    protected function advance(int $seconds): void
    {
        $this->now = $this->now->modify(sprintf('%+d seconds', $seconds));
    }

    protected function players(): Players
    {
        return new Players($this->db);
    }

    /**
     * An account made straight in the database. Its story starts where $story says: by default the
     * whole story path is behind it, so a test of anything else plays as it did before the story.
     */
    protected function makePlayer(
        string $email = 'ash@example.com',
        bool $verified = true,
        string $name = 'Ash',
        Background $background = Background::Mechanic,
        StoryStart $story = StoryStart::Done,
    ): Player {
        $players = $this->players();
        $id = $players->create($email, PasswordPolicy::hash(self::PASSWORD), $name, 6, 1990, $background, $this->now);
        if ($verified) {
            $players->markVerified($id, $this->now);
        }

        $stories = $this->stories();
        if ($story === StoryStart::Night) {
            $stories->setStep($id, 0, 0, $this->now);
        } elseif ($story === StoryStart::Done) {
            $stories->setStep($id, $stories->rules()->briefingCount(), count($stories->rules()->book()->sets), $this->now);
            $stories->setBeaten($id, true, false, $this->now);
        }

        $player = $players->find($id);
        self::assertNotNull($player);

        return $player;
    }

    /**
     * The players' stories, with the story numbers from $balance, or the real balance file.
     */
    protected function stories(?Balance $balance = null): Stories
    {
        return new Stories($this->db, StoryRules::fromBalance(
            $balance ?? Balance::load(self::ROOT . '/config/balance.php'),
            Catalog::load(self::ROOT . '/config')->story(),
        ));
    }

    /**
     * The players' boards, with the board's numbers from $balance, or the real balance file.
     */
    protected function boards(PlayerStates $states, ?Balance $balance = null): Boards
    {
        return new Boards($this->db, $states, BoardRules::fromBalance(
            $balance ?? Balance::load(self::ROOT . '/config/balance.php'),
            Catalog::load(self::ROOT . '/config')->story(),
        ), $this->logger);
    }

    protected function invite(): string
    {
        return (new InviteCodes($this->db))->create(1, 'test', $this->now)[0];
    }

    /**
     * The accounts service, with an outbox that writes to the log.
     */
    protected function accounts(?Outbox $outbox = null): Accounts
    {
        return new Accounts(
            $this->db,
            $this->players(),
            new InviteCodes($this->db),
            EmailTokens::verification($this->db),
            EmailTokens::reset($this->db),
            new RememberTokens($this->db),
            new LoginThrottle($this->db),
            new RateLimiter($this->db),
            $outbox ?? $this->outbox,
            $this->accountEmails(),
        );
    }

    protected function accountEmails(): AccountEmails
    {
        $root = (string) realpath(self::ROOT);
        $assets = new Assets($root . '/public');
        $view = new View($root . '/templates', $assets, new Art($assets), new Csrf(new ArraySessionStore()), $this->clock, false);

        return new AccountEmails($view, Palette::fromFile($root . '/public/assets/css/app.css'), 'https://dev.example.test');
    }

    /**
     * Every email written to the log so far, oldest first. Sends what is waiting in the outbox
     * first, as the front controller does once a page is out.
     *
     * @return list<array{to: string, subject: string, text: string}>
     */
    protected function sentEmails(): array
    {
        $this->outbox->flush();

        $path = $this->logger->path();
        if (!is_file($path)) {
            return [];
        }

        $emails = [];
        foreach ((array) file($path, FILE_IGNORE_NEW_LINES) as $line) {
            if (!is_string($line) || !str_contains($line, LogMailer::MESSAGE)) {
                continue;
            }
            $json = substr($line, (int) strpos($line, '{'));
            $data = json_decode($json, true);
            if (is_array($data) && is_string($data['to'] ?? null) && is_string($data['subject'] ?? null) && is_string($data['text'] ?? null)) {
                $emails[] = ['to' => $data['to'], 'subject' => $data['subject'], 'text' => $data['text']];
            }
        }

        return $emails;
    }

    /**
     * The token in the newest email's link to $path, like "/verify".
     */
    protected function tokenFromEmail(string $path): string
    {
        $emails = $this->sentEmails();
        self::assertNotSame([], $emails, 'No email was sent.');
        $last = $emails[count($emails) - 1];
        self::assertSame(1, preg_match('#' . preg_quote($path, '#') . '\?token=([0-9a-f]{64})#', $last['text'], $match), 'No link in: ' . $last['text']);

        return $match[1];
    }

    /**
     * A fight's page has one spot to land on after a move. It is the first thing in the last round, so
     * a screen reader starts with what just happened, and the round sits right over the moves, or over
     * Next once the guided fight is won.
     */
    protected static function assertLandingSpot(string $page): void
    {
        self::assertSame(1, substr_count($page, 'id="last-round"'), 'One landing spot.');
        self::assertMatchesRegularExpression(
            '#<section class="last" aria-labelledby="last-title">\s*<span class="last__land" id="last-round"></span>\s*'
                . '<h2 class="label" id="last-title">[^<]+</h2>\s*<ol class="log"(?:(?!</?section).)*</section>\s*'
                . '<(?:form class="moves"|div class="scene__actions")#s',
            $page,
            'The landing spot comes first in the last round, right over the moves.',
        );
        self::assertStringNotContainsString('id="fight"', $page, 'The old one is gone.');
    }

    protected function rows(string $table): int
    {
        $count = $this->db->fetchValue('SELECT COUNT(*) FROM ' . $table);
        self::assertIsInt($count);

        return $count;
    }

    /**
     * The player's event posts on the radio net, oldest first: each one's kind and level.
     *
     * @return list<array{string, int|null}>
     */
    protected function eventPosts(int $playerId): array
    {
        $posts = [];
        foreach ($this->db->fetchAll('SELECT event, level FROM net_posts WHERE player_id = ? AND event IS NOT NULL ORDER BY id', [$playerId]) as $row) {
            self::assertIsString($row['event']);
            $level = $row['level'];
            self::assertTrue($level === null || is_int($level));
            $posts[] = [$row['event'], $level];
        }

        return $posts;
    }
}
