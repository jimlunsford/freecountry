<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Net;

use FreeCountry\Account\Player;
use FreeCountry\Account\PlayerDeletion;
use FreeCountry\Account\WordFilter;
use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Patrol\LevelUp;
use FreeCountry\Net\EventPosts;
use FreeCountry\Net\LinkFilter;
use FreeCountry\Net\Net;
use FreeCountry\Net\NetMissing;
use FreeCountry\Net\NetRefusal;
use FreeCountry\Net\NetRefused;
use FreeCountry\Net\NetRules;
use FreeCountry\Net\Post;
use FreeCountry\Net\Posts;
use FreeCountry\Net\PostStatus;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ScriptedDice;
use FreeCountry\Tests\Support\StoryStart;

/**
 * The radio net against a real database: who may send, the checks in order, the limits, one send
 * per form, replies, reactions, follows, reply alerts and deleting.
 */
final class NetTest extends AccountTestCase
{
    private Posts $posts;

    private Player $ash;

    private Player $bo;

    protected function setUp(): void
    {
        parent::setUp();

        $this->posts = new Posts($this->db);
        $this->ash = $this->makePlayer('ash@example.com', name: 'Ash');
        $this->bo = $this->makePlayer('bo@example.com', name: 'Bo');
    }

    public function testPostingOpensAfterTheFirstBriefing(): void
    {
        $new = $this->makePlayer('new@example.com', name: 'Newcomer', story: StoryStart::Night);
        $net = $this->net();

        $theirs = $this->send($this->ash);
        self::assertFalse($net->mayPost($new->id));
        $this->assertRefused(NetRefusal::BeforeBriefing, fn () => $net->post($new->id, self::form(), 'Hello', $this->now));
        $this->assertRefused(NetRefusal::BeforeBriefing, fn () => $net->reply($new->id, $theirs, self::form(), 'Hello', $this->now));
        self::assertSame(1, $this->rows('net_posts'));

        // Reading, reactions and follows are open from the start.
        $net->react($new->id, $theirs, 'ack', null, $this->now);
        $net->follow($new->id, $this->ash->id, false, $this->now);
        self::assertSame(1, $this->posts->all($new->id, null, 20)->posts[0]->count('ack'));

        // The first briefing opens it.
        $this->stories()->setStep($new->id, 1, 1, $this->now);
        self::assertTrue($net->mayPost($new->id));
        $net->post($new->id, self::form(), 'Hello', $this->now);
        self::assertSame(2, $this->rows('net_posts'));
    }

    public function testTheChecksRunInOrder(): void
    {
        $net = $this->net();
        $new = $this->makePlayer('new@example.com', name: 'Newcomer', story: StoryStart::Night);

        // The gate comes before everything, even a link that is too long.
        $this->assertRefused(NetRefusal::BeforeBriefing, fn () => $net->post($new->id, self::form(), str_repeat('https://x.com ', 40), $this->now));
        // Then an empty box, the length, the slur filter and the link filter, in that order.
        $this->assertRefused(NetRefusal::Empty, fn () => $net->post($this->ash->id, self::form(), " \n\u{200B} ", $this->now));
        $this->assertRefused(NetRefusal::TooLong, fn () => $net->post($this->ash->id, self::form(), 'placeholderterm ' . str_repeat('x', 280), $this->now));
        $this->assertRefused(NetRefusal::Slur, fn () => $net->post($this->ash->id, self::form(), 'placeholderterm at example.com', $this->now));
        $this->assertRefused(NetRefusal::Link, fn () => $net->post($this->ash->id, self::form(), 'See example.com', $this->now));
        self::assertSame(0, $this->rows('net_posts'));
    }

    public function testTheLengthCountsCharactersAfterTrimming(): void
    {
        $net = $this->net();

        $net->post($this->ash->id, self::form(), '   ' . str_repeat('a', 280) . "  \n", $this->now);
        self::assertSame(str_repeat('a', 280), $this->posts->all($this->ash->id, null, 20)->posts[0]->body);

        $this->advance(60);
        // 280 emoji are 280 characters, though each takes more than one byte.
        $net->post($this->ash->id, self::form(), str_repeat("\u{1F4FB}", 280), $this->now);
        $this->advance(60);
        $this->assertRefused(NetRefusal::TooLong, fn () => $net->post($this->ash->id, self::form(), str_repeat('a', 281), $this->now));
    }

    public function testTheSlurFilterChecksEachWord(): void
    {
        $net = $this->net(new NetRules(280, 0, 50, 20));

        // Decision 87: each word on its own, ignoring capitals, the separators inside it and the number
        // swaps, with letters spaced out one at a time joined first. Whole words match as for names.
        foreach (['PlaceholderTerm', 'p.l.a.c.e.h.o.l.d.e.r.t.e.r.m', 'p l a c e h o l d e r t e r m', 'pl4ceh0ldert3rm', 'a sampleword here'] as $text) {
            $this->assertRefused(NetRefusal::Slur, fn () => $net->post($this->ash->id, self::form(), $text, $this->now));
        }
        // A term never shows up across two words, as it would in a name.
        foreach (['Samplewords and placeholders are fine.', 'Bring the placeholder, termites and all.'] as $text) {
            $net->post($this->ash->id, self::form(), $text, $this->now);
        }
        self::assertSame(2, $this->rows('net_posts'));
    }

    public function testTheLinkFilterLetsOrdinaryLinesThrough(): void
    {
        $net = $this->net(new NetRules(280, 0, 50, 20));

        foreach (['Columbus, Ind.', 'St. Louis', 'e.g.', 'U.S.', '1.5 miles', 'Mr. Smith said so.', 'Intel data: two trucks.', 'On file: three names.'] as $text) {
            $net->post($this->ash->id, self::form(), $text, $this->now);
        }
        self::assertSame(8, $this->rows('net_posts'));

        foreach (['https://example.com', 'www.example', 'example.com', 'EXAMPLE.ORG/path'] as $text) {
            $this->assertRefused(NetRefusal::Link, fn () => $net->post($this->ash->id, self::form(), $text, $this->now));
        }
        self::assertSame(8, $this->rows('net_posts'));
    }

    public function testOneEveryThirtySecondsPostsAndRepliesTogether(): void
    {
        $net = $this->net();
        $post = $net->post($this->ash->id, self::form(), 'One', $this->now);

        $this->advance(29);
        $this->assertRefused(NetRefusal::TooFast, fn () => $net->post($this->ash->id, self::form(), 'Two', $this->now));
        $this->assertRefused(NetRefusal::TooFast, fn () => $net->reply($this->ash->id, $post, self::form(), 'Two', $this->now));

        // Another player's wait is their own.
        $net->reply($this->bo->id, $post, self::form(), 'Bo, on the same post', $this->now);

        $this->advance(1);
        $net->reply($this->ash->id, $post, self::form(), 'Two', $this->now);
        self::assertSame(3, $this->rows('net_posts'));
    }

    public function testFiftyAGameDayFrom0400CountedTogether(): void
    {
        $net = $this->net(new NetRules(280, 0, 3, 20));
        $post = $net->post($this->ash->id, self::form(), 'One', $this->now);
        $net->reply($this->ash->id, $post, self::form(), 'Two', $this->now);

        // A refused post doesn't count.
        $this->assertRefused(NetRefusal::Link, fn () => $net->post($this->ash->id, self::form(), 'example.com', $this->now));
        $third = $net->post($this->ash->id, self::form(), 'Three', $this->now);

        // A deleted one still does.
        $net->delete($this->ash->id, $third, $this->now);
        $this->assertRefused(NetRefusal::DayLimit, fn () => $net->post($this->ash->id, self::form(), 'Four', $this->now));
        $this->assertRefused(NetRefusal::DayLimit, fn () => $net->reply($this->ash->id, $post, self::form(), 'Four', $this->now));

        // Another player's count is their own.
        $net->post($this->bo->id, self::form(), 'Mine', $this->now);

        // The count starts again at 0400 Eastern: 0900 UTC in December.
        $this->now = new \DateTimeImmutable('2026-12-04 08:59:59', new \DateTimeZone('UTC'));
        $this->assertRefused(NetRefusal::DayLimit, fn () => $net->post($this->ash->id, self::form(), 'Four', $this->now));
        $this->now = new \DateTimeImmutable('2026-12-04 09:00:00', new \DateTimeZone('UTC'));
        $net->post($this->ash->id, self::form(), 'Four', $this->now);
        self::assertSame(5, $this->rows('net_posts'));
    }

    public function testThePerDayNumberIsFiftyAndTheWaitThirty(): void
    {
        $rules = NetRules::fromBalance(Balance::load(self::ROOT . '/config/balance.php'));

        self::assertSame(280, $rules->maxLength);
        self::assertSame(30, $rules->waitSeconds);
        self::assertSame(50, $rules->perDay);
    }

    public function testFiftyThenTheDayLimit(): void
    {
        $net = $this->net();
        for ($sent = 0; $sent < 50; $sent++) {
            $net->post($this->ash->id, self::form(), 'Post ' . $sent, $this->now);
            $this->advance(30);
        }

        $this->assertRefused(NetRefusal::DayLimit, fn () => $net->post($this->ash->id, self::form(), 'Fifty-one', $this->now));
        self::assertSame(50, $this->rows('net_posts'));
    }

    public function testClearingTheLimitsStartsBothCountsAgain(): void
    {
        $net = $this->net(new NetRules(280, 30, 1, 20));
        $net->post($this->ash->id, self::form(), 'One', $this->now);
        $this->assertRefused(NetRefusal::DayLimit, fn () => $net->post($this->ash->id, self::form(), 'Two', $this->now));

        $this->advance(1);
        $this->posts->clearLimits($this->ash->id, $this->now);
        $net->post($this->ash->id, self::form(), 'Two', $this->now);
        $this->assertRefused(NetRefusal::DayLimit, fn () => $net->post($this->ash->id, self::form(), 'Three', $this->now));
    }

    public function testADoubleTapOrAResentFormSendsOnce(): void
    {
        $net = $this->net();
        $form = self::form();

        $first = $net->post($this->ash->id, $form, 'Once', $this->now);
        $this->advance(5);
        // Inside the wait, the same form finds the first post and sends nothing more.
        self::assertSame($first, $net->post($this->ash->id, $form, 'Once', $this->now));
        $this->advance(60);
        self::assertSame($first, $net->post($this->ash->id, $form, 'Once', $this->now));

        $reply = self::form();
        $answer = $net->reply($this->bo->id, $first, $reply, 'Answer', $this->now);
        self::assertSame($answer, $net->reply($this->bo->id, $first, $reply, 'Answer', $this->now));
        self::assertSame(2, $this->rows('net_posts'));

        // A form id is the form's, not anyone's: another player's form with the same id sends.
        $net->post($this->bo->id, $form, 'Mine', $this->now->modify('+1 hour'));
        self::assertSame(3, $this->rows('net_posts'));

        $this->expectException(NetMissing::class);
        $net->post($this->ash->id, 'not a form id', 'Hello', $this->now);
    }

    public function testRepliesSitOneLevelDeepOldestFirst(): void
    {
        $net = $this->net(new NetRules(280, 0, 50, 20));
        $post = $net->post($this->ash->id, self::form(), 'Contact east', $this->now);
        $first = $net->reply($this->bo->id, $post, self::form(), 'Earlier', $this->now);
        $this->advance(60);
        $second = $net->reply($this->ash->id, $post, self::form(), 'Later', $this->now);

        $replies = $this->posts->replies($this->ash->id, $post);
        self::assertSame([$first, $second], array_map(static fn (Post $reply): int => $reply->id, $replies));
        self::assertSame([$post, $post], array_map(static fn (Post $reply): ?int => $reply->parentId, $replies));
        self::assertSame(2, $this->posts->find($this->ash->id, $post)?->replies);
        // Replies show on their post's page, not on the net.
        self::assertSame([$post], array_map(static fn (Post $each): int => $each->id, $this->posts->all($this->ash->id, null, 20)->posts));

        // No replies to a reply.
        $this->expectException(NetMissing::class);
        $net->reply($this->ash->id, $first, self::form(), 'Deeper', $this->now);
    }

    public function testAReplyToAPostThatIsGone(): void
    {
        $net = $this->net(new NetRules(280, 0, 50, 20));
        $post = $net->post($this->ash->id, self::form(), 'Gone soon', $this->now);
        $net->delete($this->ash->id, $post, $this->now);

        $this->assertRefused(NetRefusal::Deleted, fn () => $net->reply($this->bo->id, $post, self::form(), 'Hello?', $this->now));

        $this->expectException(NetMissing::class);
        $net->reply($this->bo->id, 999, self::form(), 'Anyone?', $this->now);
    }

    public function testReactionsAddTakeBackAndMove(): void
    {
        $net = $this->net();
        $post = $net->post($this->ash->id, self::form(), 'Bridge is clear', $this->now);

        $net->react($this->bo->id, $post, 'ack', null, $this->now);
        $net->react($this->ash->id, $post, 'ack', null, $this->now);
        $seen = $this->posts->find($this->bo->id, $post);
        self::assertNotNull($seen);
        self::assertEquals(['ack' => 2], $seen->reactions);
        self::assertSame('ack', $seen->mine);

        // A tap on another word moves it: one per player.
        $net->react($this->bo->id, $post, 'cheer', 'ack', $this->now);
        self::assertEquals(['ack' => 1, 'cheer' => 1], $this->posts->find($this->bo->id, $post)?->reactions);

        // A second tap on the same word takes it back.
        $net->react($this->bo->id, $post, 'cheer', 'cheer', $this->now);
        self::assertEquals(['ack' => 1], $this->posts->find($this->bo->id, $post)?->reactions);
        self::assertNull($this->posts->find($this->bo->id, $post)?->mine);
        self::assertSame(1, $this->rows('net_reactions'));
    }

    public function testAReactionFromAnOutOfDatePageChangesNothing(): void
    {
        $net = $this->net();
        $post = $net->post($this->ash->id, self::form(), 'Bridge is clear', $this->now);
        $net->react($this->bo->id, $post, 'ack', null, $this->now);

        // A double tap sends the same form twice: the second finds the page out of date.
        $net->react($this->bo->id, $post, 'ack', null, $this->now);
        $once = $this->posts->find($this->bo->id, $post);
        self::assertSame(['ack' => 1], $once?->reactions);
        $net->react($this->bo->id, $post, 'support', 'cheer', $this->now);
        $still = $this->posts->find($this->bo->id, $post);
        self::assertSame('ack', $still?->mine);
    }

    public function testRepliesTakeReactionsAndDeletedPostsTakeNone(): void
    {
        $net = $this->net(new NetRules(280, 0, 50, 20));
        $post = $net->post($this->ash->id, self::form(), 'Up', $this->now);
        $reply = $net->reply($this->bo->id, $post, self::form(), 'A reply', $this->now);
        $net->react($this->ash->id, $reply, 'support', null, $this->now);
        self::assertSame(['support' => 1], $this->posts->replies($this->ash->id, $post)[0]->reactions);

        $net->delete($this->bo->id, $reply, $this->now);
        $this->assertRefused(NetRefusal::Deleted, fn () => $net->react($this->ash->id, $reply, 'ack', null, $this->now));

        $this->expectException(NetMissing::class);
        $net->react($this->ash->id, $post, 'salute', null, $this->now);
    }

    public function testFollowAndUnfollowButNeverYourself(): void
    {
        $net = $this->net(new NetRules(280, 0, 50, 20));
        $cy = $this->makePlayer('cy@example.com', name: 'Cy');
        $fromBo = $net->post($this->bo->id, self::form(), 'Bo here', $this->now);
        $net->post($cy->id, self::form(), 'Cy here', $this->now);
        $net->post($this->ash->id, self::form(), 'Ash here', $this->now);

        self::assertTrue($this->posts->following($this->ash->id, null, 20)->isEmpty());

        $net->follow($this->ash->id, $this->bo->id, false, $this->now);
        self::assertTrue($this->posts->follows($this->ash->id, $this->bo->id));
        self::assertFalse($this->posts->follows($this->bo->id, $this->ash->id));
        // Following lists only the followed players' posts.
        self::assertSame([$fromBo], array_map(static fn (Post $each): int => $each->id, $this->posts->following($this->ash->id, null, 20)->posts));

        // A resent form changes nothing; a tap on Following stops.
        $net->follow($this->ash->id, $this->bo->id, false, $this->now);
        self::assertSame(1, $this->rows('net_follows'));
        $net->follow($this->ash->id, $this->bo->id, true, $this->now);
        self::assertFalse($this->posts->follows($this->ash->id, $this->bo->id));
        $net->follow($this->ash->id, $this->bo->id, true, $this->now);
        self::assertFalse($this->posts->follows($this->ash->id, $this->bo->id));

        $this->expectException(NetMissing::class);
        $net->follow($this->ash->id, $this->ash->id, false, $this->now);
    }

    public function testNobodyFollowsAPlayerWhoIsNotThere(): void
    {
        $this->expectException(NetMissing::class);
        $this->net()->follow($this->ash->id, 999, false, $this->now);
    }

    public function testReplyAlertsCountOtherPlayersRepliesUntilSeen(): void
    {
        $net = $this->net(new NetRules(280, 0, 50, 20));
        $mine = $net->post($this->ash->id, self::form(), 'Mine', $this->now);
        $other = $net->post($this->ash->id, self::form(), 'Also mine', $this->now);
        $theirs = $net->post($this->bo->id, self::form(), 'Theirs', $this->now);

        $net->reply($this->bo->id, $mine, self::form(), 'One', $this->now);
        $net->reply($this->bo->id, $other, self::form(), 'Two', $this->now);
        $newest = $net->reply($this->bo->id, $mine, self::form(), 'Three', $this->now);
        // The player's own replies don't count, under their posts or anyone's, nor do reactions or follows.
        $net->reply($this->ash->id, $mine, self::form(), 'Me', $this->now);
        $net->reply($this->ash->id, $theirs, self::form(), 'Me too', $this->now);
        $net->react($this->bo->id, $mine, 'ack', null, $this->now);
        $net->follow($this->bo->id, $this->ash->id, false, $this->now);

        self::assertSame(3, $this->posts->newReplyCount($this->ash->id));
        self::assertSame(1, $this->posts->newReplyCount($this->bo->id));

        $alerts = $this->posts->replyAlerts($this->ash->id);
        self::assertSame([$mine, $other], array_map(static fn ($alert): int => $alert->post->id, $alerts));
        self::assertSame([2, 1], array_map(static fn ($alert): int => $alert->count, $alerts));
        self::assertSame($newest, $alerts[0]->newest);

        $this->posts->markSeen($this->ash->id, $newest, $this->now);
        self::assertSame(0, $this->posts->newReplyCount($this->ash->id));
        self::assertSame([], $this->posts->replyAlerts($this->ash->id));

        // A seen mark never moves back, and a new reply counts again.
        $this->posts->markSeen($this->ash->id, 1, $this->now);
        self::assertSame(0, $this->posts->newReplyCount($this->ash->id));
        $net->reply($this->bo->id, $other, self::form(), 'Four', $this->now);
        self::assertSame(1, $this->posts->newReplyCount($this->ash->id));
    }

    public function testADeletedReplyNoLongerCounts(): void
    {
        $net = $this->net(new NetRules(280, 0, 50, 20));
        $mine = $net->post($this->ash->id, self::form(), 'Mine', $this->now);
        $reply = $net->reply($this->bo->id, $mine, self::form(), 'Oops', $this->now);
        self::assertSame(1, $this->posts->newReplyCount($this->ash->id));

        $net->delete($this->bo->id, $reply, $this->now);
        self::assertSame(0, $this->posts->newReplyCount($this->ash->id));
    }

    public function testDeleteOnlyYourOwnKeepsRepliesAndTakesReactions(): void
    {
        $net = $this->net(new NetRules(280, 0, 50, 20));
        $post = $net->post($this->ash->id, self::form(), 'Spelled it wrong', $this->now);
        $reply = $net->reply($this->bo->id, $post, self::form(), 'Ha', $this->now);
        $net->react($this->bo->id, $post, 'cheer', null, $this->now);

        try {
            $net->delete($this->bo->id, $post, $this->now);
            self::fail('Only its player deletes a post.');
        } catch (NetMissing) {
        }

        $net->delete($this->ash->id, $post, $this->now);
        $gone = $this->posts->find($this->ash->id, $post);
        self::assertSame(PostStatus::Deleted, $gone?->status);
        self::assertSame('', $gone->body);
        self::assertSame([], $gone->reactions);
        self::assertSame(0, $this->rows('net_reactions'));
        // Its replies stay under it.
        self::assertSame([$reply], array_map(static fn (Post $each): int => $each->id, $this->posts->replies($this->ash->id, $post)));
        // It keeps its place on the net, as the deleted line.
        self::assertSame([$post], array_map(static fn (Post $each): int => $each->id, $this->posts->all($this->bo->id, null, 20)->posts));

        // Deleting it again changes nothing.
        $net->delete($this->ash->id, $post, $this->now);
        self::assertSame(2, $this->rows('net_posts'));
    }

    public function testAHiddenPostShowsOnlyToItsAuthor(): void
    {
        $net = $this->net();
        $post = $net->post($this->ash->id, self::form(), 'Reported', $this->now);
        // Prompt 3 hides a post after three reports. Nothing sets this yet.
        $this->db->execute('UPDATE net_posts SET status = ? WHERE id = ?', [PostStatus::Hidden->value, $post]);

        self::assertNotNull($this->posts->find($this->ash->id, $post));
        self::assertNull($this->posts->find($this->bo->id, $post));
        self::assertTrue($this->posts->all($this->bo->id, null, 20)->isEmpty());

        $this->expectException(NetMissing::class);
        $net->react($this->bo->id, $post, 'ack', null, $this->now);
    }

    public function testPagesRunNewestFirstWithNoPostTwice(): void
    {
        $net = $this->net(new NetRules(280, 0, 50, 2));
        $ids = [];
        foreach (['One', 'Two', 'Three', 'Four', 'Five'] as $text) {
            $ids[] = $net->post($this->ash->id, self::form(), $text, $this->now);
        }

        $first = $this->posts->all($this->bo->id, null, 2);
        self::assertSame([$ids[4], $ids[3]], array_map(static fn (Post $each): int => $each->id, $first->posts));
        self::assertSame($ids[3], $first->older);

        // A post sent while the player reads doesn't push one out of sight on the next page.
        $net->post($this->bo->id, self::form(), 'Meanwhile', $this->now);
        $second = $this->posts->all($this->bo->id, $first->older, 2);
        self::assertSame([$ids[2], $ids[1]], array_map(static fn (Post $each): int => $each->id, $second->posts));
        $last = $this->posts->all($this->bo->id, $second->older, 2);
        self::assertSame([$ids[0]], array_map(static fn (Post $each): int => $each->id, $last->posts));
        self::assertNull($last->older);

        $page = $this->posts->byPlayer($this->ash->id, $this->bo->id, null, 2);
        self::assertCount(1, $page->posts);
        self::assertSame('Meanwhile', $page->posts[0]->body);
    }

    public function testTheNetNeverTouchesTheGameDay(): void
    {
        $before = [$this->rows('player_state'), $this->rows('patrols'), $this->rows('player_story')];
        $net = $this->net();
        $post = $net->post($this->ash->id, self::form(), 'Out on patrol', $this->now);
        $net->react($this->bo->id, $post, 'ack', null, $this->now);
        $net->follow($this->bo->id, $this->ash->id, false, $this->now);
        $net->delete($this->ash->id, $post, $this->now);

        self::assertSame($before, [$this->rows('player_state'), $this->rows('patrols'), $this->rows('player_story')]);
    }

    public function testEventPostsComeBeforeTheFirstBriefingAndCountTowardNoLimit(): void
    {
        $new = $this->makePlayer('new@example.com', name: 'Newcomer', story: StoryStart::Night);
        $events = $this->events(new ScriptedDice(4, 9));

        self::assertNotNull($events->levelUp($new->id, new LevelUp(1, 2), $this->now));
        self::assertSame([['level-up', 2]], $this->eventPosts($new->id), 'Before the first briefing too.');

        // With a day's limit of 1 and a 30-second wait, a post still goes out right after an event post.
        self::assertNotNull($events->runWon($this->ash->id, 'bakalar', $this->now));
        $this->net(new NetRules(280, 30, 1, 20))->post($this->ash->id, self::form(), 'Right after', $this->now);
        self::assertSame([['bakalar-beaten', null]], $this->eventPosts($this->ash->id));
        self::assertSame(1, $this->posts->sentSince($this->ash->id, $this->now->modify('-1 day')));

        // An event post shows like any post, marked as from the game, and takes reactions and replies.
        $post = $this->posts->find($this->bo->id, $this->eventIds($this->ash->id)[0]);
        self::assertTrue($post?->isEvent());
        self::assertSame([9, null, ''], [$post->pick, $post->level, $post->body]);
        $net = $this->net(new NetRules(280, 0, 50, 20));
        $net->react($this->bo->id, $post->id, 'cheer', null, $this->now);
        $net->reply($this->bo->id, $post->id, self::form(), 'Hooray', $this->now);
        self::assertSame(1, $this->posts->newReplyCount($this->ash->id), 'A reply under it counts toward its player\'s alerts.');
    }

    public function testEventPostsFollowTheSettingButTheDevToolPostsAnyKind(): void
    {
        $this->posts->setEventPosts($this->ash->id, false, $this->now);
        $dice = new ScriptedDice(1, 2, 3);
        $events = $this->events($dice);

        self::assertNull($events->levelUp($this->ash->id, new LevelUp(1, 2), $this->now));
        self::assertNull($events->runWon($this->ash->id, 'bakalar', $this->now));
        self::assertNull($events->runWon($this->ash->id, 'nowhere', $this->now), 'Only the runs config/net.php names.');
        self::assertSame([], $dice->asked);
        self::assertFalse($this->posts->player($this->ash->id)->eventPosts);
        self::assertTrue($this->posts->player($this->bo->id)->eventPosts, 'On by default.');

        foreach (Catalog::load(self::ROOT . '/config')->net()->eventKinds as $kind) {
            $events->make($this->ash->id, $kind, 7, $this->now);
        }
        self::assertSame([['level-up', 7], ['bakalar-beaten', null], ['columbus-freed', null]], $this->eventPosts($this->ash->id));
    }

    public function testDeletingAnAccountLeavesTheDeletedLineInItsPlace(): void
    {
        $net = $this->net(new NetRules(280, 0, 50, 20));
        $post = $net->post($this->ash->id, self::form(), 'My words', $this->now);
        $theirs = $net->post($this->bo->id, self::form(), 'Bo here', $this->now);
        $reply = $net->reply($this->bo->id, $post, self::form(), 'Bo replies', $this->now);
        $mineUnder = $net->reply($this->ash->id, $theirs, self::form(), 'Ash replies', $this->now);
        $net->react($this->bo->id, $post, 'ack', null, $this->now);
        $net->react($this->ash->id, $theirs, 'cheer', null, $this->now);
        $net->follow($this->ash->id, $this->bo->id, false, $this->now);
        $net->follow($this->bo->id, $this->ash->id, false, $this->now);
        $this->posts->markSeen($this->ash->id, $reply, $this->now);

        $removed = (new PlayerDeletion($this->db))->delete($this->ash);

        self::assertNotNull($removed);
        self::assertSame(2, $removed['net_reactions']);
        self::assertSame(2, $removed['net_follows']);
        self::assertSame(2, $removed['net_posts']);
        self::assertSame(1, $removed['player_net']);
        self::assertSame(0, $this->rows('net_reactions'));
        self::assertSame(0, $this->rows('net_follows'));
        self::assertSame(0, $this->tally('SELECT COUNT(*) FROM player_net WHERE player_id = ?', [$this->ash->id]));

        // Their posts and replies keep their places as the deleted line, with nothing of theirs in them.
        foreach ([$post, $mineUnder] as $id) {
            $gone = $this->posts->find($this->bo->id, $id);
            self::assertSame(PostStatus::Deleted, $gone?->status);
            self::assertNull($gone->playerId);
            self::assertNull($gone->playerName);
            self::assertSame('', $gone->body);
        }
        // Other players' replies keep their place under them.
        self::assertSame([$reply], array_map(static fn (Post $each): int => $each->id, $this->posts->replies($this->bo->id, $post)));
        self::assertSame(0, $this->tally('SELECT COUNT(*) FROM net_posts WHERE parent_player_id IS NOT NULL AND parent_player_id NOT IN (SELECT id FROM players)'));
    }

    public function testAPostWhosePlayerIsGoneShowsTheDeletedLineAfterARollback(): void
    {
        $net = $this->net(new NetRules(280, 0, 50, 20));
        $post = $net->post($this->ash->id, self::form(), 'My words', $this->now);
        $reply = $net->reply($this->ash->id, $post, self::form(), 'And more', $this->now);
        // The release before deletes an account without touching the net: the foreign key leaves
        // the player's posts live, with no player.
        $this->db->execute('UPDATE net_posts SET player_id = NULL, parent_player_id = NULL WHERE player_id = ?', [$this->ash->id]);

        foreach ([$post, $reply] as $id) {
            $gone = $this->posts->find($this->bo->id, $id);
            self::assertSame(PostStatus::Deleted, $gone?->status);
            self::assertSame('', $gone->body);
        }
        self::assertSame(PostStatus::Deleted, $this->posts->all($this->bo->id, null, 20)->posts[0]->status);

        $this->assertRefused(NetRefusal::Deleted, fn () => $net->react($this->bo->id, $post, 'ack', null, $this->now));
        $this->assertRefused(NetRefusal::Deleted, fn () => $net->reply($this->bo->id, $post, self::form(), 'Hello?', $this->now));
        self::assertSame(0, $this->rows('net_reactions'));
    }

    private function net(?NetRules $rules = null): Net
    {
        $book = Catalog::load(self::ROOT . '/config')->net();

        return new Net(
            $this->db,
            $this->posts,
            $rules ?? NetRules::fromBalance(Balance::load(self::ROOT . '/config/balance.php')),
            $book,
            $this->stories(),
            $this->clock,
            new WordFilter(['contains' => ['placeholderterm'], 'whole_word' => ['sampleword']]),
            new LinkFilter($book->linkDomains),
            $this->logger,
        );
    }

    private function events(ScriptedDice $dice): EventPosts
    {
        return new EventPosts($this->db, $this->posts, Catalog::load(self::ROOT . '/config')->net(), $dice, $this->logger);
    }

    /**
     * The ids of the player's event posts, oldest first.
     *
     * @return list<int>
     */
    private function eventIds(int $playerId): array
    {
        $ids = [];
        foreach ($this->db->fetchAll('SELECT id FROM net_posts WHERE player_id = ? AND event IS NOT NULL ORDER BY id', [$playerId]) as $row) {
            self::assertIsInt($row['id']);
            $ids[] = $row['id'];
        }

        return $ids;
    }

    /**
     * A post by the player, sent now, with the real limits out of the way.
     */
    private function send(Player $player): int
    {
        return $this->net(new NetRules(280, 0, 50, 20))->post($player->id, self::form(), 'A post', $this->now);
    }

    private static function form(): string
    {
        return Net::formId();
    }

    /**
     * @param \Closure(): mixed $send
     */
    private function assertRefused(NetRefusal $refusal, \Closure $send): void
    {
        try {
            $send();
            self::fail(sprintf('Expected the net to refuse with %s.', $refusal->name));
        } catch (NetRefused $refused) {
            self::assertSame($refusal, $refused->refusal);
        }
    }

    /**
     * @param list<int> $params
     */
    private function tally(string $sql, array $params = []): int
    {
        $count = $this->db->fetchValue($sql, $params);
        self::assertIsInt($count);

        return $count;
    }
}
