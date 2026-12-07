<?php

declare(strict_types=1);

namespace FreeCountry\Net;

use FreeCountry\Account\PlayerName;
use FreeCountry\Account\WordFilter;
use FreeCountry\Clock\GameClock;
use FreeCountry\Database\Database;
use FreeCountry\Game\Story\Stories;
use FreeCountry\Support\Logger;
use FreeCountry\Support\Time;

/**
 * The radio net: posts and replies, deleting your own, reactions and follows.
 *
 * Every action is one transaction that locks the player's own net row first (Posts::lock()), so one
 * player's actions go one at a time. The net never locks or changes the player's game day: an open
 * fight, event or run, or being out until 0400, closes nothing here.
 *
 * Before a post or reply goes out it passes, in this order: the first-briefing gate, the length (an
 * empty box first), the slur filter, the link filter, then the two limits, the day's first. Each
 * refusal is a NetRefused with the content line to show, and changes nothing, so a refused post
 * doesn't count toward the limits. Every write form carries a one-time id: a double tap or a resent
 * form finds the post the first one sent and sends nothing more.
 *
 * Prompt 3 refuses a muted player's posts, replies and reactions next to the gate, in mayPost() and
 * react(), and a blocked player's follow and reply in follow() and reply().
 */
final class Net
{
    /** A write form's one-time id: 32 lowercase hex digits. */
    public const FORM_ID = '/\A[0-9a-f]{32}\z/';

    public function __construct(
        private readonly Database $db,
        private readonly Posts $posts,
        private readonly NetRules $rules,
        private readonly NetBook $book,
        private readonly Stories $stories,
        private readonly GameClock $clock,
        private readonly WordFilter $slurs,
        private readonly LinkFilter $links,
        private readonly Logger $logger,
    ) {
    }

    public function rules(): NetRules
    {
        return $this->rules;
    }

    public function book(): NetBook
    {
        return $this->book;
    }

    public function posts(): Posts
    {
        return $this->posts;
    }

    /**
     * A new one-time id for a write form.
     */
    public static function formId(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * True when the player may post and reply: once they have had the first briefing (decision 74).
     */
    public function mayPost(int $playerId): bool
    {
        return $this->rules->opensFor($this->stories->current($playerId));
    }

    /**
     * Send a post.
     *
     * @return int The post's id.
     * @throws NetRefused
     */
    public function post(int $playerId, string $formId, string $text, \DateTimeImmutable $now): int
    {
        return $this->send($playerId, null, $formId, $text, $now);
    }

    /**
     * Send a reply under a post. A reply takes no replies of its own (decision 70), and a deleted
     * post takes none.
     *
     * @return int The reply's id.
     * @throws NetRefused
     * @throws NetMissing When there is no such post, or it is a reply.
     */
    public function reply(int $playerId, int $postId, string $formId, string $text, \DateTimeImmutable $now): int
    {
        return $this->send($playerId, $postId, $formId, $text, $now);
    }

    /**
     * Delete the player's own post or reply (decision 80): its words and its reactions go, and its
     * replies stay. Deleting it twice changes nothing more.
     *
     * @throws NetMissing When there is no such post, or it isn't theirs.
     */
    public function delete(int $playerId, int $postId, \DateTimeImmutable $now): void
    {
        $this->db->transaction(function () use ($playerId, $postId, $now): void {
            $this->posts->lock($playerId, $now);
            $post = $this->posts->lockPost($postId);
            if ($post === null || $post['player'] !== $playerId) {
                throw new NetMissing();
            }

            if ($post['status'] === PostStatus::Live) {
                $this->posts->markDeleted($postId, $now);
                $this->logger->info('Net post deleted', ['player' => $playerId, 'post' => $postId]);
            }
        });
    }

    /**
     * Tap a reaction on a post or reply (decisions 71 and 81). The first tap adds the player's
     * reaction, a second tap on the same word takes it back, and a tap on another word moves it. The
     * form carries the reaction the page showed as theirs: when that is out of date, from a second tab
     * or a double tap, nothing changes.
     *
     * @param string|null $had The player's reaction the page showed, or null for none.
     * @throws NetRefused When the post was deleted.
     * @throws NetMissing When there is no such post, or no such reaction.
     */
    public function react(int $playerId, int $postId, string $reaction, ?string $had, \DateTimeImmutable $now): void
    {
        if (!$this->book->isReaction($reaction) || ($had !== null && !$this->book->isReaction($had))) {
            throw new NetMissing();
        }

        $this->db->transaction(function () use ($playerId, $postId, $reaction, $had, $now): void {
            $this->posts->lock($playerId, $now);
            $post = $this->posts->lockPost($postId, share: true);
            if ($post === null || ($post['status'] === PostStatus::Hidden && $post['player'] !== $playerId)) {
                throw new NetMissing();
            }
            if ($post['status'] !== PostStatus::Live) {
                throw new NetRefused(NetRefusal::Deleted);
            }

            $current = $this->posts->lockReaction($postId, $playerId);
            if ($current !== $had) {
                return;
            }

            $this->posts->setReaction($postId, $playerId, $current === $reaction ? null : $reaction, $now);
        });
    }

    /**
     * Follow a player, or stop with a tap on Following. One-way, with no approval, and nobody follows
     * themselves. The form carries whether the page showed Following: when that is out of date,
     * nothing changes.
     *
     * @throws NetMissing When the player follows themselves or there is no such player.
     */
    public function follow(int $playerId, int $otherId, bool $wasFollowing, \DateTimeImmutable $now): void
    {
        if ($playerId === $otherId) {
            throw new NetMissing();
        }

        $this->db->transaction(function () use ($playerId, $otherId, $wasFollowing, $now): void {
            $this->posts->lock($playerId, $now);
            if ($this->db->fetchValue('SELECT 1 FROM players WHERE id = ?', [$otherId]) === null) {
                throw new NetMissing();
            }
            $following = $this->db->fetchValue('SELECT 1 FROM net_follows WHERE follower_id = ? AND followed_id = ? FOR UPDATE', [$playerId, $otherId]) !== null;
            if ($following !== $wasFollowing) {
                return;
            }

            $this->posts->setFollow($playerId, $otherId, !$wasFollowing, $now);
        });
    }

    /**
     * For the dev tools: a post or a reply as any player. It skips the gate and the limits, and still
     * checks the length and the filters, so the net never carries what a player couldn't send.
     *
     * @return int The post's id.
     * @throws NetRefused
     * @throws NetMissing When the reply's post is missing or a reply.
     */
    public function sendAs(int $playerId, ?int $parentId, string $text, \DateTimeImmutable $now): int
    {
        return $this->db->transaction(function () use ($playerId, $parentId, $text, $now): int {
            $this->posts->lock($playerId, $now);
            $parentPlayer = $parentId === null ? null : $this->parent($parentId, $playerId);
            $body = $this->checked($text);

            return $this->posts->insert($playerId, $parentId, $parentPlayer, $body, null, $now);
        });
    }

    /**
     * Send a post or a reply, after every check, in order.
     *
     * @throws NetRefused
     * @throws NetMissing
     */
    private function send(int $playerId, ?int $parentId, string $formId, string $text, \DateTimeImmutable $now): int
    {
        if (preg_match(self::FORM_ID, $formId) !== 1) {
            throw new NetMissing();
        }

        return $this->db->transaction(function () use ($playerId, $parentId, $formId, $text, $now): int {
            $net = $this->posts->lock($playerId, $now);
            $sent = $this->posts->sentFrom($playerId, $formId);
            if ($sent !== null) {
                return $sent;
            }

            if (!$this->mayPost($playerId)) {
                throw new NetRefused(NetRefusal::BeforeBriefing);
            }

            $parentPlayer = $parentId === null ? null : $this->parent($parentId, $playerId);
            $body = $this->checked($text);
            $this->checkLimits($net, $now);

            $id = $this->posts->insert($playerId, $parentId, $parentPlayer, $body, $formId, $now);
            $this->logger->info($parentId === null ? 'Net post sent' : 'Net reply sent', ['player' => $playerId, 'post' => $id]);

            return $id;
        });
    }

    /**
     * The post a reply goes under, locked so it stays live until the reply is in: its player, whose
     * reply alerts the reply counts toward.
     *
     * @throws NetRefused When the post was deleted.
     * @throws NetMissing When there is no such post, or it is a reply.
     */
    private function parent(int $parentId, int $playerId): ?int
    {
        $parent = $this->posts->lockPost($parentId, share: true);
        if ($parent === null || $parent['parent'] !== null || ($parent['status'] === PostStatus::Hidden && $parent['player'] !== $playerId)) {
            throw new NetMissing();
        }
        if ($parent['status'] !== PostStatus::Live) {
            throw new NetRefused(NetRefusal::Deleted);
        }

        return $parent['player'];
    }

    /**
     * The text, cleaned, once it passes the length and the filters.
     *
     * @throws NetRefused
     */
    private function checked(string $text): string
    {
        $body = PostText::clean($text);

        $refusal = match (true) {
            PostText::isBlank($body) => NetRefusal::Empty,
            PostText::tooLong($body, $this->rules->maxLength) => NetRefusal::TooLong,
            $this->slurs->matchesPost(PlayerName::key($body)) => NetRefusal::Slur,
            $this->links->matches($body) => NetRefusal::Link,
            default => null,
        };
        if ($refusal !== null) {
            throw new NetRefused($refusal);
        }

        return $body;
    }

    /**
     * The two limits (decision 73): so many a game day from 0400, then the wait after the last one,
     * which runs across 0400 too. Posts and replies count together, deleted ones too. The dev tools
     * can start both counts again from a moment, in player_net.limits_from.
     *
     * @throws NetRefused
     */
    private function checkLimits(PlayerNet $net, \DateTimeImmutable $now): void
    {
        $dayFrom = self::later($this->clock->dayStarts($this->clock->day($now)), $net->limitsFrom);
        if ($this->posts->sentSince($net->playerId, $dayFrom) >= $this->rules->perDay) {
            throw new NetRefused(NetRefusal::DayLimit);
        }

        $last = $this->posts->lastSent($net->playerId, self::later(Time::plus($now, -$this->rules->waitSeconds), $net->limitsFrom));
        if ($last !== null && $now->getTimestamp() - $last->getTimestamp() < $this->rules->waitSeconds) {
            throw new NetRefused(NetRefusal::TooFast);
        }
    }

    /**
     * The later of a moment and, when there is one, the moment the dev tools cleared the limits.
     */
    private static function later(\DateTimeImmutable $moment, ?\DateTimeImmutable $limitsFrom): \DateTimeImmutable
    {
        return $limitsFrom !== null && $limitsFrom > $moment ? $limitsFrom : $moment;
    }
}
