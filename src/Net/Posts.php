<?php

declare(strict_types=1);

namespace FreeCountry\Net;

use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Support\Time;

/**
 * The net's tables (migrations/0020_create_net.sql): posts and replies in net_posts, reactions in
 * net_reactions, follows in net_follows and each player's own row in player_net. Reads for the
 * screens, and the writes Net and EventPosts make inside their transactions.
 *
 * Every page reads newest first, a page at a time, by keyset: the next page starts below the last id
 * shown, so a post sent while a player reads never shows twice or pushes one out of sight.
 *
 * What a player sees: every post and reply, except one hidden pending reports (decision 83), which
 * only its author sees. Nothing hides a post yet: prompt 3 sets that status, and leaves out blocked
 * players' posts, in visible().
 */
final class Posts
{
    private const COLUMNS = 'p.id, p.player_id, pl.name AS player_name, p.parent_id, p.event, p.pick, p.level, p.body, p.status, p.created_at';

    private const FROM = 'net_posts p LEFT JOIN players pl ON pl.id = p.player_id';

    private const NET_COLUMNS = 'player_id, seen_reply_id, event_posts, limits_from';

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * The player's own row on the net, as it stands.
     */
    public function player(int $playerId): PlayerNet
    {
        $row = $this->db->fetchOne('SELECT ' . self::NET_COLUMNS . ' FROM player_net WHERE player_id = ?', [$playerId]);

        return $row === null ? PlayerNet::fresh($playerId) : self::netFrom($row);
    }

    /**
     * Like player(), but the row stays locked until the transaction ends. Makes the row first when
     * there is none. The net locks last, after the day, the patrol, the run, the story and the board.
     * Every net action locks the player's row first, so one player's posts, replies, reactions and
     * follows go one at a time.
     */
    public function lock(int $playerId, \DateTimeInterface $now): PlayerNet
    {
        $this->db->execute(
            'INSERT INTO player_net (player_id, created_at, updated_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE player_id = player_id',
            [$playerId, Time::db($now), Time::db($now)],
        );
        $row = $this->db->fetchOne('SELECT ' . self::NET_COLUMNS . ' FROM player_net WHERE player_id = ? FOR UPDATE', [$playerId])
            ?? throw new \RuntimeException(sprintf('No net row for player %d.', $playerId));

        return self::netFrom($row);
    }

    /**
     * A post or reply as the player sees it, with its counts, or null when there is none they can see.
     */
    public function find(int $viewerId, int $id): ?Post
    {
        [$visible, $params] = self::visible($viewerId);
        $row = $this->db->fetchOne('SELECT ' . self::COLUMNS . ' FROM ' . self::FROM . ' WHERE p.id = ? AND ' . $visible, [$id, ...$params]);

        return $row === null ? null : $this->counted($viewerId, [self::postFrom($row)])[0];
    }

    /**
     * The All tab: every post, newest first, a page at a time. Replies show on their post's page.
     *
     * Borrowed from Bonumark Stream 0.8.7, _bonumark_stream/app/stream-order.php: the keyset seek in
     * bms_stream_query_each(), which reads the rows after a cursor in the timeline's order instead of
     * counting past an offset. Here the cursor is the last post's id, since ids follow the order sent.
     */
    public function all(int $viewerId, ?int $before, int $size): PostPage
    {
        [$visible, $params] = self::visible($viewerId);

        return $this->page(
            $viewerId,
            'SELECT ' . self::COLUMNS . ' FROM ' . self::FROM . ' WHERE p.parent_id IS NULL AND ' . $visible,
            $params,
            $before,
            $size,
        );
    }

    /**
     * The Following tab: posts by the players this player follows, event posts included, newest
     * first, a page at a time.
     */
    public function following(int $viewerId, ?int $before, int $size): PostPage
    {
        [$visible, $params] = self::visible($viewerId);

        return $this->page(
            $viewerId,
            'SELECT ' . self::COLUMNS . ' FROM net_follows f JOIN net_posts p ON p.player_id = f.followed_id LEFT JOIN players pl ON pl.id = p.player_id'
            . ' WHERE f.follower_id = ? AND p.parent_id IS NULL AND ' . $visible,
            [$viewerId, ...$params],
            $before,
            $size,
        );
    }

    /**
     * A player's posts, event posts included, newest first, a page at a time, for their page.
     *
     * Borrowed from Bonumark Stream 0.8.7, _bonumark_stream/app/profiles.php: the profile timeline in
     * bms_account_recent_stream_posts(), one author's posts, newest first, paged here like the net.
     */
    public function byPlayer(int $viewerId, int $playerId, ?int $before, int $size): PostPage
    {
        [$visible, $params] = self::visible($viewerId);

        return $this->page(
            $viewerId,
            'SELECT ' . self::COLUMNS . ' FROM ' . self::FROM . ' WHERE p.player_id = ? AND p.parent_id IS NULL AND ' . $visible,
            [$playerId, ...$params],
            $before,
            $size,
        );
    }

    /**
     * A post's replies, oldest first, one level deep (decision 70).
     *
     * Borrowed from Bonumark Stream 0.8.7, _bonumark_stream/app/comments.php: the comment list in
     * bms_list_comments_for_slug(), a post's comments oldest first with each commenter's name joined
     * in. A reply here keeps its place when its player's account is gone: it shows the deleted line.
     *
     * @return list<Post>
     */
    public function replies(int $viewerId, int $postId): array
    {
        [$visible, $params] = self::visible($viewerId);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM ' . self::FROM . ' WHERE p.parent_id = ? AND ' . $visible . ' ORDER BY p.id ASC',
            [$postId, ...$params],
        );

        return $this->counted($viewerId, array_map(self::postFrom(...), $rows));
    }

    /**
     * How many new replies wait under the player's posts: replies by other players since the newest
     * the player has seen (decision 78). One indexed query, for the tab bar on every page.
     */
    public function newReplyCount(int $playerId): int
    {
        return $this->count(
            'SELECT COUNT(*) FROM net_posts r WHERE r.parent_player_id = ?'
            . ' AND r.id > COALESCE((SELECT n.seen_reply_id FROM player_net n WHERE n.player_id = ?), 0)'
            . " AND r.player_id <> ? AND r.status = 'live'",
            [$playerId, $playerId, $playerId],
        );
    }

    /**
     * The player's posts with new replies, the post with the newest reply first, and how many.
     *
     * @return list<ReplyAlert>
     */
    public function replyAlerts(int $playerId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT r.parent_id, COUNT(*) AS replies, MAX(r.id) AS newest FROM net_posts r WHERE r.parent_player_id = ?'
            . ' AND r.id > COALESCE((SELECT n.seen_reply_id FROM player_net n WHERE n.player_id = ?), 0)'
            . " AND r.player_id <> ? AND r.status = 'live' GROUP BY r.parent_id ORDER BY newest DESC",
            [$playerId, $playerId, $playerId],
        );
        if ($rows === []) {
            return [];
        }

        $posts = [];
        foreach ($this->byIds($playerId, array_map(static fn (array $row): int => Row::int($row, 'parent_id'), $rows)) as $post) {
            $posts[$post->id] = $post;
        }

        $alerts = [];
        foreach ($rows as $row) {
            $post = $posts[Row::int($row, 'parent_id')] ?? null;
            if ($post !== null) {
                $alerts[] = new ReplyAlert($post, Row::int($row, 'replies'), Row::int($row, 'newest'));
            }
        }

        return $alerts;
    }

    /**
     * Mark the player's replies seen, up to this reply. Never moves the mark back.
     */
    public function markSeen(int $playerId, int $replyId, \DateTimeInterface $now): void
    {
        $this->db->execute(
            'INSERT INTO player_net (player_id, seen_reply_id, created_at, updated_at) VALUES (?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE seen_reply_id = GREATEST(seen_reply_id, ?), updated_at = ?',
            [$playerId, $replyId, Time::db($now), Time::db($now), $replyId, Time::db($now)],
        );
    }

    /**
     * True when the one player follows the other.
     */
    public function follows(int $followerId, int $followedId): bool
    {
        return $this->db->fetchValue('SELECT 1 FROM net_follows WHERE follower_id = ? AND followed_id = ?', [$followerId, $followedId]) !== null;
    }

    /**
     * The post a write names, locked until the transaction ends, or null when there is none.
     *
     * @return array{player: int|null, parent: int|null, status: PostStatus}|null
     */
    public function lockPost(int $id, bool $share = false): ?array
    {
        $row = $this->db->fetchOne(
            'SELECT player_id, parent_id, status FROM net_posts WHERE id = ?' . ($share ? ' LOCK IN SHARE MODE' : ' FOR UPDATE'),
            [$id],
        );

        return $row === null ? null : [
            'player' => Row::nullableInt($row, 'player_id'),
            'parent' => Row::nullableInt($row, 'parent_id'),
            'status' => self::statusOf(Row::nullableInt($row, 'player_id'), Row::string($row, 'status')),
        ];
    }

    /**
     * The post or reply this player already sent from this form, or null. A double tap or a resent
     * form finds the first one and sends nothing more.
     */
    public function sentFrom(int $playerId, string $formId): ?int
    {
        $id = $this->db->fetchValue('SELECT id FROM net_posts WHERE player_id = ? AND form_id = ?', [$playerId, $formId]);

        return is_int($id) ? $id : null;
    }

    /**
     * How many posts and replies the player sent since a moment, deleted ones included. Event posts
     * don't count (section 8).
     *
     * Borrowed from Bonumark Stream 0.8.7, _bonumark_stream/app/comments.php: the per-account count
     * in a window in bms_comment_enforce_rate_limits(). Here the window starts at 0400, or when the
     * dev tools last cleared the player's limits.
     */
    public function sentSince(int $playerId, \DateTimeInterface $since): int
    {
        return $this->count(
            'SELECT COUNT(*) FROM net_posts WHERE player_id = ? AND created_at >= ? AND event IS NULL',
            [$playerId, Time::db($since)],
        );
    }

    /**
     * When the player last sent a post or reply, since a moment, or null.
     */
    public function lastSent(int $playerId, \DateTimeInterface $since): ?\DateTimeImmutable
    {
        $value = $this->db->fetchValue(
            'SELECT MAX(created_at) FROM net_posts WHERE player_id = ? AND created_at >= ? AND event IS NULL',
            [$playerId, Time::db($since)],
        );

        return is_string($value) ? Time::fromDb($value) : null;
    }

    /**
     * Store a post or reply and return its id. A reply names its post and that post's player, whose
     * reply alerts it counts toward.
     *
     * Borrowed from Bonumark Stream 0.8.7, _bonumark_stream/app/comments.php: the insert in
     * bms_create_comment(), one row per comment with its parent and its account, the text stored as
     * typed and escaped only when it shows.
     */
    public function insert(
        int $playerId,
        ?int $parentId,
        ?int $parentPlayerId,
        string $body,
        ?string $formId,
        \DateTimeInterface $now,
    ): int {
        $this->db->execute(
            'INSERT INTO net_posts (player_id, parent_id, parent_player_id, body, status, form_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$playerId, $parentId, $parentPlayerId, $body, PostStatus::Live->value, $formId, Time::db($now)],
        );

        return $this->db->lastInsertId();
    }

    /**
     * Store an event post for a player and return its id: its kind, the number that picks its line
     * and, for a level-up, the new level. Its words come from the content when it shows.
     */
    public function insertEvent(int $playerId, string $kind, int $pick, ?int $level, \DateTimeInterface $now): int
    {
        $this->db->execute(
            'INSERT INTO net_posts (player_id, event, pick, level, body, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$playerId, $kind, $pick, $level, '', PostStatus::Live->value, Time::db($now)],
        );

        return $this->db->lastInsertId();
    }

    /**
     * A post or reply its player deleted: its words go, and so do its reactions (decision 80). Its
     * replies stay under it.
     */
    public function markDeleted(int $id, \DateTimeInterface $now): void
    {
        $this->db->execute(
            'UPDATE net_posts SET status = ?, body = ?, deleted_at = ? WHERE id = ?',
            [PostStatus::Deleted->value, '', Time::db($now), $id],
        );
        $this->db->execute('DELETE FROM net_reactions WHERE post_id = ?', [$id]);
    }

    /**
     * The player's reaction to a post, locked until the transaction ends, or null.
     */
    public function lockReaction(int $postId, int $playerId): ?string
    {
        $value = $this->db->fetchValue('SELECT reaction FROM net_reactions WHERE post_id = ? AND player_id = ? FOR UPDATE', [$postId, $playerId]);

        return is_string($value) ? $value : null;
    }

    /**
     * Set the player's reaction to a post, or take it back with null.
     */
    public function setReaction(int $postId, int $playerId, ?string $reaction, \DateTimeInterface $now): void
    {
        if ($reaction === null) {
            $this->db->execute('DELETE FROM net_reactions WHERE post_id = ? AND player_id = ?', [$postId, $playerId]);

            return;
        }

        $this->db->execute(
            'INSERT INTO net_reactions (post_id, player_id, reaction, created_at) VALUES (?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE reaction = ?, created_at = ?',
            [$postId, $playerId, $reaction, Time::db($now), $reaction, Time::db($now)],
        );
    }

    /**
     * Follow a player, or stop.
     */
    public function setFollow(int $followerId, int $followedId, bool $follow, \DateTimeInterface $now): void
    {
        if ($follow) {
            $this->db->execute(
                'INSERT INTO net_follows (follower_id, followed_id, created_at) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE follower_id = follower_id',
                [$followerId, $followedId, Time::db($now)],
            );

            return;
        }

        $this->db->execute('DELETE FROM net_follows WHERE follower_id = ? AND followed_id = ?', [$followerId, $followedId]);
    }

    /**
     * Set whether the game makes event posts for the player. Prompt 3 puts the switch in Settings.
     */
    public function setEventPosts(int $playerId, bool $on, \DateTimeInterface $now): void
    {
        $this->db->transaction(function () use ($playerId, $on, $now): void {
            $this->lock($playerId, $now);
            $this->db->execute('UPDATE player_net SET event_posts = ?, updated_at = ? WHERE player_id = ?', [$on, Time::db($now), $playerId]);
        });
    }

    /**
     * Count the player's limits from now on: the dev tools' "clear the wait and the day's count".
     */
    public function clearLimits(int $playerId, \DateTimeInterface $now): void
    {
        $this->db->transaction(function () use ($playerId, $now): void {
            $this->lock($playerId, $now);
            $this->db->execute('UPDATE player_net SET limits_from = ?, updated_at = ? WHERE player_id = ?', [Time::db($now), Time::db($now), $playerId]);
        });
    }

    /**
     * Fill the net with test posts for the dev tools, to page through: one a minute up to now, across
     * the players in turn. They count toward their players' limits like any post.
     *
     * @param non-empty-list<int> $playerIds
     * @param \Closure(int, int): string $words The text of post $n of $count.
     * @return int How many went up.
     */
    public function fill(array $playerIds, int $count, \Closure $words, \DateTimeImmutable $now): int
    {
        return $this->db->transaction(function () use ($playerIds, $count, $words, $now): int {
            for ($n = 1; $n <= $count; $n++) {
                $this->insert($playerIds[($n - 1) % count($playerIds)], null, null, $words($n, $count), null, Time::plus($now, ($n - $count) * 60));
            }

            return $count;
        });
    }

    /**
     * How many posts and replies the net holds, for the dev tools.
     */
    public function total(): int
    {
        return $this->count('SELECT COUNT(*) FROM net_posts', []);
    }

    /**
     * Take every post, reply and reaction off the net, for the dev tools. Follows and each player's
     * settings stay. The seen marks go back to the start.
     *
     * @return int How many posts and replies went.
     */
    public function clear(\DateTimeInterface $now): int
    {
        return $this->db->transaction(function () use ($now): int {
            $posts = $this->total();
            $this->db->execute('DELETE FROM net_reactions');
            // Replies first, so no row is left pointing at a post that is gone.
            $this->db->execute('DELETE FROM net_posts WHERE parent_id IS NOT NULL');
            $this->db->execute('DELETE FROM net_posts');
            $this->db->execute('UPDATE player_net SET seen_reply_id = 0, updated_at = ?', [Time::db($now)]);

            return $posts;
        });
    }

    /**
     * The visibility rule every read uses, and its values: a post hidden pending reports shows only
     * to its author (decision 83). Prompt 3 sets that status and leaves blocked players out here.
     *
     * @return array{string, list<int|string>}
     */
    private static function visible(int $viewerId): array
    {
        return ['(p.status <> ? OR p.player_id = ?)', [PostStatus::Hidden->value, $viewerId]];
    }

    /**
     * One page of posts: the query's rows below $before, newest first, with one more read to know
     * whether an older page follows.
     *
     * @param list<int|string> $params
     */
    private function page(int $viewerId, string $select, array $params, ?int $before, int $size): PostPage
    {
        $sql = $select . ($before !== null ? ' AND p.id < ?' : '') . ' ORDER BY p.id DESC LIMIT ?';
        $rows = $this->db->fetchAll($sql, [...$params, ...($before !== null ? [$before] : []), $size + 1]);

        $posts = array_map(self::postFrom(...), array_slice($rows, 0, $size));
        $older = count($rows) > $size && $posts !== [] ? $posts[count($posts) - 1]->id : null;

        return new PostPage($this->counted($viewerId, $posts), $older);
    }

    /**
     * Posts by id, as the player sees them, with their counts.
     *
     * @param non-empty-list<int> $ids
     * @return list<Post>
     */
    private function byIds(int $viewerId, array $ids): array
    {
        [$visible, $params] = self::visible($viewerId);
        $rows = $this->db->fetchAll(
            'SELECT ' . self::COLUMNS . ' FROM ' . self::FROM . ' WHERE p.id IN (' . self::marks($ids) . ') AND ' . $visible,
            [...$ids, ...$params],
        );

        return $this->counted($viewerId, array_map(self::postFrom(...), $rows));
    }

    /**
     * The posts with their reactions counted, the player's own reaction marked, and, for posts that
     * aren't replies, their replies counted. Three queries for the whole list.
     *
     * @param list<Post> $posts
     * @return list<Post>
     */
    private function counted(int $viewerId, array $posts): array
    {
        if ($posts === []) {
            return [];
        }

        $ids = array_map(static fn (Post $post): int => $post->id, $posts);
        $marks = self::marks($ids);

        $reactions = [];
        foreach ($this->db->fetchAll('SELECT post_id, reaction, COUNT(*) AS players FROM net_reactions WHERE post_id IN (' . $marks . ') GROUP BY post_id, reaction', $ids) as $row) {
            $reactions[Row::int($row, 'post_id')][Row::string($row, 'reaction')] = Row::int($row, 'players');
        }

        $mine = [];
        foreach ($this->db->fetchAll('SELECT post_id, reaction FROM net_reactions WHERE player_id = ? AND post_id IN (' . $marks . ')', [$viewerId, ...$ids]) as $row) {
            $mine[Row::int($row, 'post_id')] = Row::string($row, 'reaction');
        }

        // Only a post has replies. A reply has none of its own (decision 70).
        $replies = [];
        $parents = array_map(static fn (Post $post): int => $post->id, array_values(array_filter($posts, static fn (Post $post): bool => !$post->isReply())));
        if ($parents !== []) {
            [$visible, $params] = self::visible($viewerId);
            foreach ($this->db->fetchAll(
                'SELECT p.parent_id, COUNT(*) AS replies FROM net_posts p WHERE p.parent_id IN (' . self::marks($parents) . ') AND ' . $visible . ' GROUP BY p.parent_id',
                [...$parents, ...$params],
            ) as $row) {
                $replies[Row::int($row, 'parent_id')] = Row::int($row, 'replies');
            }
        }

        return array_map(
            static fn (Post $post): Post => $post->withCounts($reactions[$post->id] ?? [], $mine[$post->id] ?? null, $replies[$post->id] ?? 0),
            $posts,
        );
    }

    /**
     * "?, ?, ?" for a list of values. Only the placeholders go in the SQL, never the values.
     *
     * @param non-empty-list<int> $values
     */
    private static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    /**
     * A COUNT(*) query's number.
     *
     * @param list<int|string> $params
     */
    private function count(string $sql, array $params): int
    {
        $count = $this->db->fetchValue($sql, $params);
        if (!is_int($count)) {
            throw new \UnexpectedValueException('Counting net rows did not return a number.');
        }

        return $count;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function postFrom(array $row): Post
    {
        $playerId = Row::nullableInt($row, 'player_id');

        return new Post(
            Row::int($row, 'id'),
            $playerId,
            Row::nullableString($row, 'player_name'),
            Row::nullableInt($row, 'parent_id'),
            Row::nullableString($row, 'event'),
            Row::nullableInt($row, 'pick'),
            Row::nullableInt($row, 'level'),
            $playerId === null ? '' : Row::string($row, 'body'),
            self::statusOf($playerId, Row::string($row, 'status')),
            Row::time($row, 'created_at'),
        );
    }

    /**
     * A post or reply's status as the net shows it. One with no player is deleted, words and all:
     * this release marks it deleted when its player's account goes, and the release before, after a
     * rollback, only leaves it with no player. A removed one stays removed.
     */
    private static function statusOf(?int $playerId, string $status): PostStatus
    {
        $stored = PostStatus::from($status);

        return $playerId === null && $stored !== PostStatus::Removed ? PostStatus::Deleted : $stored;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function netFrom(array $row): PlayerNet
    {
        return new PlayerNet(
            Row::int($row, 'player_id'),
            Row::int($row, 'seen_reply_id'),
            Row::int($row, 'event_posts') === 1,
            Row::nullableTime($row, 'limits_from'),
        );
    }
}
