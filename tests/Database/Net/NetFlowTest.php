<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Net;

use FreeCountry\App;
use FreeCountry\Balance\Balance;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Dice;
use FreeCountry\Http\Response;
use FreeCountry\Net\EventPosts;
use FreeCountry\Net\Posts;
use FreeCountry\Security\Csrf;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ArraySessionStore;
use FreeCountry\Tests\Support\Browser;
use FreeCountry\Tests\Support\FakeHttpClient;
use FreeCountry\Tests\Support\ScriptedDice;
use FreeCountry\Tests\Support\StoryStart;

/**
 * The radio net on its screens, through whole requests, with the sample content: the gate, posting,
 * the refusals with the text kept, replies, reactions, follows and the Following tab, the reply
 * number on the Safehouse tab and the Radio net button, deleting, paging, escaping, CSRF and the
 * dev tools. The test clock starts at 1000 EST on Dec 3, 2026.
 */
final class NetFlowTest extends AccountTestCase
{
    private const DELETED = 'Placeholder radio net line (deleted).';

    private ScriptedDice $dice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dice = new ScriptedDice();
    }

    public function testBeforeTheFirstBriefingAPlayerReadsReactsAndFollowsThenPostsAfterIt(): void
    {
        $bo = $this->makePlayer('bo@example.com', name: 'Bo')->id;
        $theirs = $this->sendAs($bo, 'Contact at the bridge.');
        $browser = $this->loggedIn(StoryStart::Night);

        $net = $browser->get('/net');
        self::assertSame(200, $net->status);
        foreach ([
            '<title>Radio net | Free Country</title>',
            'scene-safehouse',
            'Placeholder radio net line (before_briefing).',
            'Contact at the bridge.',
            '<a class="post__name" href="/net/player/' . $bo . '">Bo</a>',
            '<time class="post__when" datetime="2026-12-03T15:00:00+00:00">1000</time>',
            '<a class="net-tabs__tab" href="/net" aria-current="page">All</a>',
            '<a class="net-tabs__tab" href="/net?tab=following" aria-current="false">Following</a>',
            'Placeholder about line (bonumark).',
        ] as $text) {
            self::assertStringContainsString($text, $net->body, $text);
        }
        self::assertStringNotContainsString('<textarea', $net->body, 'No write box before the first briefing.');
        self::assertStringContainsString('<a class="tabbar__item" href="/safehouse" aria-current="page">', $net->body, 'The tab bar marks Safehouse.');

        // The server refuses a post too, and the line says why.
        $this->assertRedirect('/net#write', $browser->post('/net/post', ['form_id' => self::formId(), 'text' => 'Hello']));
        self::assertSame(1, $this->rows('net_posts'));
        $this->assertRedirect('/net/post/' . $theirs . '#write', $browser->post('/net/post/' . $theirs . '/reply', ['form_id' => self::formId(), 'text' => 'Hello']));
        self::assertSame(1, $this->rows('net_posts'));

        // Reactions and follows are open from the start.
        $this->assertRedirect('/net#post-' . $theirs, $browser->post('/net/post/' . $theirs . '/react', ['reaction' => 'ack', 'had' => '', 'back' => '/net']));
        $net = $browser->get('/net')->body;
        self::assertStringContainsString('<button class="react" type="submit" aria-pressed="true">', $net);
        self::assertStringContainsString('<span class="react__word">Sample ack</span>', $net);
        self::assertStringContainsString('<span class="react__count"><span class="sr-only">, </span>1</span>', $net);

        $page = $browser->get('/net/player/' . $bo)->body;
        self::assertStringContainsString('<span>Sample follow</span>', $page);
        $this->assertRedirect('/net/player/' . $bo, $browser->post('/net/player/' . $bo . '/follow', ['following' => '0', 'back' => '/net/player/' . $bo]));
        self::assertStringContainsString('<span>Sample following</span>', $browser->get('/net/player/' . $bo)->body);
        self::assertStringContainsString('Contact at the bridge.', $browser->get('/net?tab=following')->body);

        // The first briefing opens the box.
        $this->stories()->setStep($this->playerId(), 1, 1, $this->now);
        $net = $browser->get('/net')->body;
        self::assertStringContainsString('<textarea class="input write__text" id="write-text" name="text"', $net);
        self::assertStringContainsString('<span>Sample send</span>', $net);
        self::assertStringNotContainsString('Placeholder radio net line (before_briefing).', $net);

        $form = self::hidden($net, 'form_id');
        $sent = $browser->post('/net/post', ['form_id' => $form, 'text' => "On my way.\nTwo minutes."]);
        $id = $this->lastPost();
        $this->assertRedirect('/net#post-' . $id, $sent);
        $this->assertRedirect('/net#post-' . $id, $browser->post('/net/post', ['form_id' => $form, 'text' => "On my way.\nTwo minutes."]), 'A double tap.');
        self::assertSame(2, $this->rows('net_posts'));
        self::assertStringContainsString('<p class="post__text">On my way.<br>' . "\n" . 'Two minutes.</p>', $browser->get('/net')->body, 'Line breaks are kept.');
    }

    public function testEachRefusalShowsItsLineAndKeepsTheText(): void
    {
        $browser = $this->loggedIn(StoryStart::Done);

        foreach ([
            [str_repeat('x', 281), 'Placeholder radio net line (too_long), 280.'],
            ['A placeholderterm here', 'Placeholder radio net line (slur).'],
            ['Find us at example.com', 'Placeholder radio net line (link).'],
        ] as [$text, $line]) {
            $this->assertRedirect('/net#write', $browser->post('/net/post', ['form_id' => self::formId(), 'text' => $text]));
            $net = $browser->get('/net')->body;
            self::assertStringContainsString($line, $net);
            self::assertStringContainsString('name="text" rows="2" placeholder="Placeholder radio net line (write_box)." required>' . e($text) . '</textarea>', $net, 'The text stays in the box.');
            self::assertStringNotContainsString($line, $browser->get('/net')->body, 'Once.');
        }

        $browser->post('/net/post', ['form_id' => self::formId(), 'text' => 'First']);
        $this->assertRedirect('/net#write', $browser->post('/net/post', ['form_id' => self::formId(), 'text' => 'Second']));
        $net = $browser->get('/net')->body;
        self::assertStringContainsString('Placeholder radio net line (too_fast), 30.', $net);
        self::assertStringContainsString('required>Second</textarea>', $net);
        self::assertSame(1, $this->rows('net_posts'), 'Refused posts never went out.');

        // A reply's refusal comes back under its post.
        $post = $this->lastPost();
        $this->assertRedirect('/net/post/' . $post . '#write', $browser->post('/net/post/' . $post . '/reply', ['form_id' => self::formId(), 'text' => 'Too soon']));
        $thread = $browser->get('/net/post/' . $post)->body;
        self::assertStringContainsString('Placeholder radio net line (too_fast), 30.', $thread);
        self::assertStringContainsString('required>Too soon</textarea>', $thread);
    }

    public function testAReplyShowsItsNumberOnTheTabAndTheButtonUntilTheNetIsOpened(): void
    {
        $bo = $this->makePlayer('bo@example.com', name: 'Bo')->id;
        $browser = $this->loggedIn(StoryStart::Done);
        $browser->post('/net/post', ['form_id' => self::formId(), 'text' => 'Need a medic.']);
        $mine = $this->lastPost();
        $this->sendAs($this->playerId(), 'And ammo.', $mine);

        self::assertStringNotContainsString('tabbar__count', $browser->get('/safehouse')->body, 'The player\'s own replies don\'t count.');

        $this->sendAs($bo, 'On my way.', $mine);
        $this->sendAs($bo, 'Two minutes out.', $mine);
        foreach (['/safehouse', '/town', '/patrol'] as $path) {
            $page = $browser->get($path)->body;
            self::assertStringContainsString('<span class="count tabbar__count" aria-hidden="true">2</span>', $page, $path);
            self::assertStringContainsString('<span class="sr-only">, 2 new replies</span>', $page, $path);
        }
        $safehouse = $browser->get('/safehouse')->body;
        self::assertSame(1, preg_match('#<a class="btn scr__line net-button" href="/net">.*?</a>#s', $safehouse, $button), 'The Radio net button.');
        self::assertStringContainsString('<span>Radio net<span class="sr-only">, 2 new replies</span></span>', $button[0]);
        self::assertStringContainsString('<span class="count " aria-hidden="true">2</span>', $button[0]);

        $net = $browser->get('/net')->body;
        $alerts = strpos($net, 'New replies');
        $box = strpos($net, '<form class="write"');
        self::assertNotFalse($alerts);
        self::assertNotFalse($box);
        self::assertLessThan($box, $alerts, 'New replies show first, above the write box.');
        self::assertStringContainsString('<a class="net-alerts__item" href="/net/post/' . $mine . '">', $net);
        self::assertStringContainsString('<span class="net-alerts__count">2 new replies</span>', $net);
        self::assertStringNotContainsString('tabbar__count', $net, 'Opening the net marks them seen.');

        self::assertStringNotContainsString('tabbar__count', $browser->get('/safehouse')->body);
        self::assertStringNotContainsString('New replies', $browser->get('/net')->body);

        $thread = $browser->get('/net/post/' . $mine)->body;
        $first = strpos($thread, 'And ammo.');
        $last = strpos($thread, 'Two minutes out.');
        self::assertNotFalse($first);
        self::assertNotFalse($last);
        self::assertLessThan($last, $first, 'Oldest first.');
        self::assertSame(3, substr_count($thread, 'class="post post--reply"'));
        self::assertSame(1, substr_count($thread, '<textarea'), 'One reply box, under the post. A reply has none.');
    }

    public function testDeletingAsksFirstThenShowsTheDeletedLineWithTheRepliesKept(): void
    {
        $bo = $this->makePlayer('bo@example.com', name: 'Bo')->id;
        $theirs = $this->sendAs($bo, 'Not yours to delete.');
        $browser = $this->loggedIn(StoryStart::Done);
        $browser->post('/net/post', ['form_id' => self::formId(), 'text' => 'Wrong grid square.']);
        $mine = $this->lastPost();
        $this->sendAs($bo, 'Which one?', $mine);
        $browser->post('/net/post/' . $mine . '/react', ['reaction' => 'cheer', 'had' => '', 'back' => '/net']);

        $net = $browser->get('/net')->body;
        self::assertStringContainsString('<a class="post__delete" href="/net/post/' . $mine . '/delete?back=%2Fnet">Delete</a>', $net);
        self::assertSame(1, substr_count($net, 'class="post__delete"'), 'Only on the player\'s own.');

        $confirm = $browser->get('/net/post/' . $mine . '/delete?back=%2Fnet')->body;
        self::assertStringContainsString('Delete this post?', $confirm);
        self::assertStringContainsString('Keep it', $confirm);
        self::assertStringContainsString('<form method="post" action="/net/post/' . $mine . '/delete"', $confirm, 'A form that posts, never a JavaScript dialog.');
        self::assertStringNotContainsString('onclick', $confirm);
        self::assertSame(404, $browser->get('/net/post/' . $theirs . '/delete')->status);
        self::assertSame(404, $browser->post('/net/post/' . $theirs . '/delete', ['back' => '/net'])->status);

        $this->assertRedirect('/net#post-' . $mine, $browser->post('/net/post/' . $mine . '/delete', ['back' => '/net']));
        $net = $browser->get('/net')->body;
        self::assertStringContainsString(self::DELETED, $net);
        self::assertStringNotContainsString('Wrong grid square.', $net);
        self::assertSame(0, $this->rows('net_reactions'), 'Its reactions go.');
        $thread = $browser->get('/net/post/' . $mine)->body;
        self::assertStringContainsString('Which one?', $thread, 'Its replies stay.');
        self::assertStringContainsString(self::DELETED, $thread);
        self::assertStringNotContainsString('<textarea', $thread, 'No replies under a deleted post.');
    }

    public function testPagesFollowingAndAPlayersOwnPage(): void
    {
        $bo = $this->makePlayer('bo@example.com', name: 'Bo')->id;
        $browser = $this->loggedIn(StoryStart::Done);
        (new Posts($this->db))->fill([$bo], 25, static fn (int $n, int $of): string => sprintf('Fill post %d of %d.', $n, $of), $this->now);

        $net = $browser->get('/net')->body;
        self::assertSame(20, substr_count($net, '<article class="post"'));
        self::assertStringContainsString('Fill post 25 of 25.', $net);
        self::assertStringNotContainsString('Fill post 5 of 25.', $net);
        self::assertSame(1, preg_match('#href="(/net\?before=\d+)"><span class="btn__label"><span>Older posts#', $net, $older));
        $page = $browser->get(html_entity_decode($older[1]))->body;
        self::assertSame(5, substr_count($page, '<article class="post"'));
        self::assertStringContainsString('Fill post 1 of 25.', $page);
        self::assertStringContainsString('Newest posts', $page);
        self::assertStringNotContainsString('Older posts', $page);

        self::assertStringContainsString('Placeholder radio net line (following_empty).', $browser->get('/net?tab=following')->body);
        $browser->post('/net/player/' . $bo . '/follow', ['following' => '0', 'back' => '/net/player/' . $bo]);
        self::assertStringContainsString('Fill post 25 of 25.', $browser->get('/net?tab=following')->body);

        $own = $browser->get('/net/player/' . $this->playerId())->body;
        self::assertStringNotContainsString('net-follow', $own, 'No Follow on your own page.');
        self::assertSame(404, $browser->post('/net/player/' . $this->playerId() . '/follow', ['following' => '0', 'back' => '/net'])->status, 'Nobody follows themselves.');
        self::assertSame(404, $browser->get('/net/player/999999')->status);
        self::assertSame(404, $browser->get('/net/post/999999')->status);

        (new Posts($this->db))->clear($this->now);
        self::assertStringContainsString('Placeholder radio net line (all_empty).', $browser->get('/net')->body);
    }

    public function testPlayerTextIsEscapedAndANameIsFilledInOnce(): void
    {
        $odd = $this->makePlayer('odd@example.com', name: '{level} <b>Odd</b>')->id;
        $this->sendAs($odd, '<script>alert(1)</script> & {name}');
        $this->events(new ScriptedDice(0))->make($odd, Catalog::load(self::ROOT . '/config')->net()->eventKind('level-up') ?? self::fail('No level-up kind.'), 7, $this->now);
        $browser = $this->loggedIn(StoryStart::Done);

        $net = $browser->get('/net')->body;
        self::assertStringNotContainsString('<script>alert', $net);
        self::assertStringNotContainsString('<b>Odd</b>', $net);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; &amp; {name}', $net);
        self::assertStringContainsString('>{level} &lt;b&gt;Odd&lt;/b&gt;</a>', $net);
        self::assertMatchesRegularExpression('#Placeholder event post \(level_up\) (one|two): \{level\} &lt;b&gt;Odd&lt;/b&gt;, level 7\.#', $net, 'The name as written, never read again for placeholders.');
        self::assertStringContainsString('<span class="badge">From the game</span>', $net);

        $page = $browser->get('/net/player/' . $odd)->body;
        self::assertStringContainsString('<title>{level} &lt;b&gt;Odd&lt;/b&gt; | Free Country</title>', $page);
    }

    public function testEveryNetFormCarriesTheTokenAndAForgedOneChangesNothing(): void
    {
        $bo = $this->makePlayer('bo@example.com', name: 'Bo')->id;
        $theirs = $this->sendAs($bo, 'Bo here.');
        $browser = $this->loggedIn(StoryStart::Done, admin: true);
        $browser->post('/net/post', ['form_id' => self::formId(), 'text' => 'Mine.']);
        $mine = $this->lastPost();

        foreach (['/net', '/net/post/' . $theirs, '/net/player/' . $bo, '/net/post/' . $mine . '/delete', '/dev/net'] as $path) {
            $page = $browser->get($path)->body;
            $forms = substr_count($page, 'method="post"');
            self::assertGreaterThan(0, $forms, $path);
            self::assertSame($forms, substr_count($page, 'name="' . Csrf::FIELD . '"'), $path);
        }

        $before = [$this->rows('net_posts'), $this->rows('net_reactions'), $this->rows('net_follows')];
        foreach ([
            ['/net/post', ['form_id' => self::formId(), 'text' => 'Forged']],
            ['/net/post/' . $theirs . '/reply', ['form_id' => self::formId(), 'text' => 'Forged']],
            ['/net/post/' . $theirs . '/react', ['reaction' => 'ack', 'had' => '', 'back' => '/net']],
            ['/net/post/' . $mine . '/delete', ['back' => '/net']],
            ['/net/player/' . $bo . '/follow', ['following' => '0', 'back' => '/net']],
            ['/dev/net', ['tool' => 'clear']],
        ] as [$path, $fields]) {
            self::assertSame(403, $browser->postForged($path, $fields)->status, $path);
        }
        self::assertSame($before, [$this->rows('net_posts'), $this->rows('net_reactions'), $this->rows('net_follows')]);
    }

    public function testTheNetIsBehindTheNightGateAndLoggedInOnly(): void
    {
        $browser = $this->loggedIn(StoryStart::None);
        $this->assertRedirect('/invasion-night', $browser->get('/net'));
        $this->assertRedirect('/invasion-night', $browser->get('/net/player/' . $this->playerId()));

        $out = $this->loggedIn(StoryStart::Done, email: 'bo@example.com', name: 'Bo')->reopened();
        $out->cookies = [];
        $this->assertRedirect('/login', $out->get('/net'));
    }

    public function testTheDevToolsPostAsAnyoneMakeEventPostsClearLimitsFillAndClear(): void
    {
        $bo = $this->makePlayer('bo@example.com', name: 'Bo', story: StoryStart::Night)->id;
        $browser = $this->loggedIn(StoryStart::Done, admin: true);
        $tools = $browser->get('/dev/net')->body;
        self::assertStringContainsString('<option value="' . $bo . '">Bo</option>', $tools);
        self::assertStringContainsString('href="/dev/net"', $browser->get('/dev/tools')->body);

        $browser->post('/net/post', ['form_id' => self::formId(), 'text' => 'Mine.']);
        $mine = $this->lastPost();
        $this->dice->then(0, 1, 2);
        $tools = [
            [['tool' => 'send', 'player' => (string) $bo, 'parent' => '', 'text' => 'Bo, before his briefing.'], 'Posted as Bo: post'],
            [['tool' => 'send', 'player' => (string) $bo, 'parent' => (string) $mine, 'text' => 'Bo replies.'], 'Replied as Bo under post ' . $mine],
            [['tool' => 'send', 'player' => (string) $bo, 'parent' => '', 'text' => 'example.com'], 'Placeholder radio net line (link).'],
            [['tool' => 'event', 'player' => (string) $bo, 'kind' => 'level-up'], 'Posted a level-up event post for Bo'],
            [['tool' => 'event', 'player' => (string) $bo, 'kind' => 'bakalar-beaten'], 'Posted a bakalar-beaten event post for Bo'],
            [['tool' => 'event', 'player' => (string) $bo, 'kind' => 'columbus-freed'], 'Posted a columbus-freed event post for Bo'],
            [['tool' => 'fill', 'count' => '45'], 'Put up 45 test posts across 2 players'],
            [['tool' => 'fill', 'count' => '501'], 'Enter a number of posts from 1 to 500.'],
            // The fill's last post is Ash's, a moment ago: inside the 30 seconds, until the limits clear.
            [['tool' => 'limits', 'player' => (string) $this->playerId()], 'Ash can send again now'],
        ];
        foreach ($tools as [$fields, $message]) {
            if ($fields['tool'] === 'limits') {
                $this->advance(1);
                $this->assertRedirect('/net#write', $browser->post('/net/post', ['form_id' => self::formId(), 'text' => 'Too soon.']));
            }
            $this->assertRedirect('/dev/net', $browser->post('/dev/net', $fields));
            self::assertStringContainsString(e($message), $browser->get('/dev/net')->body, $fields['tool']);
        }
        self::assertSame(0, $this->dice->left());

        // The reply counts toward Ash's alerts, and the limits are clear: Ash sends right away.
        self::assertStringContainsString('<span class="count tabbar__count" aria-hidden="true">1</span>', $browser->get('/safehouse')->body);
        $this->assertRedirect('/net#post-' . ($this->lastPost() + 1), $browser->post('/net/post', ['form_id' => self::formId(), 'text' => 'Right away.']));
        self::assertSame([['level-up', 1], ['bakalar-beaten', null], ['columbus-freed', null]], $this->eventPosts($bo));

        $this->assertRedirect('/dev/net', $browser->post('/dev/net', ['tool' => 'clear']));
        self::assertStringContainsString('Cleared the net', $browser->get('/dev/net')->body);
        self::assertSame(0, $this->rows('net_posts'));
        self::assertSame(10, substr_count($this->log(), 'Dev tool used'), 'Every use is logged.');
    }

    public function testTheDevToolsAreForAdminsInDevelopmentOnly(): void
    {
        $player = $this->loggedIn(StoryStart::Done);
        self::assertSame(404, $player->get('/dev/net')->status);
        self::assertSame(404, $player->post('/dev/net', ['tool' => 'clear'])->status);

        $production = $this->loggedIn(StoryStart::Done, admin: true, environment: 'production', email: 'bo@example.com', name: 'Bo');
        self::assertSame(404, $production->get('/dev/net')->status);
        self::assertSame(404, $production->post('/dev/net', ['tool' => 'clear'])->status);
        self::assertStringNotContainsString('Dev tool used', $this->log());
    }

    public function testTheRealNumbersAreTheOnesTheScreensUse(): void
    {
        $balance = Balance::load(self::ROOT . '/config/balance.php');

        self::assertSame([280, 30, 50, 20], [
            $balance->int('net.max_length'),
            $balance->int('net.wait_seconds'),
            $balance->int('net.per_day'),
            $balance->int('net.page_size'),
        ]);
    }

    private function loggedIn(
        StoryStart $story,
        bool $admin = false,
        string $environment = 'development',
        string $email = 'ash@example.com',
        string $name = 'Ash',
    ): Browser {
        $this->makePlayer(email: $email, name: $name, story: $story);
        if ($admin) {
            self::assertTrue($this->players()->setAdmin($email, true));
        }

        $root = (string) realpath(self::ROOT);
        $config = (new ConfigLoader($root))->fromArray([
            'app' => ['env' => $environment, 'url' => 'https://dev.example.test', 'test_error_button' => false],
            'db' => self::settings(),
            'session' => ['secure' => true],
            'log' => ['path' => $this->logger->path()],
            'mail' => ['transport' => $environment === 'production' ? 'smtp' : 'log', 'smtp' => ['host' => 'smtp.example.test', 'port' => 465, 'user' => 'unused', 'password' => 'unused']],
            'content' => ['path' => ''],
        ]);

        $browser = new Browser(fn (ArraySessionStore $session): App => new App(
            $root,
            $config,
            $this->logger,
            $session,
            $this->clock,
            FakeHttpClient::clean(),
            null,
            $this->dice,
        ));
        $this->assertRedirect('/town', $browser->post('/login', ['email' => $email, 'password' => self::PASSWORD]));

        return $browser;
    }

    /**
     * A post or reply as another player, the way the dev tools send one: no gate and no limits.
     */
    private function sendAs(int $playerId, string $text, ?int $parent = null): int
    {
        $posts = new Posts($this->db);
        $parentPlayer = $parent === null ? null : $posts->find($playerId, $parent)?->playerId;

        return $posts->insert($playerId, $parent, $parentPlayer, $text, null, $this->now);
    }

    private function events(Dice $dice): EventPosts
    {
        return new EventPosts($this->db, new Posts($this->db), Catalog::load(self::ROOT . '/config')->net(), $dice, $this->logger);
    }

    private function lastPost(): int
    {
        $id = $this->db->fetchValue('SELECT MAX(id) FROM net_posts');
        self::assertIsInt($id);

        return $id;
    }

    private function playerId(): int
    {
        $player = $this->players()->findByEmail('ash@example.com');
        self::assertNotNull($player);

        return $player->id;
    }

    private static function formId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * The value of the page's first hidden field with this name.
     */
    private static function hidden(string $page, string $name): string
    {
        self::assertSame(1, preg_match('#<input type="hidden" name="' . preg_quote($name, '#') . '" value="([^"]*)">#', $page, $match), 'No field ' . $name);

        return html_entity_decode($match[1]);
    }

    private function log(): string
    {
        return is_file($this->logger->path()) ? (string) file_get_contents($this->logger->path()) : '';
    }

    private function assertRedirect(string $location, Response $response, string $message = ''): void
    {
        self::assertContains($response->status, [302, 303], $message . ' ' . $response->body);
        self::assertSame($location, $response->header('Location'), $message);
    }
}
