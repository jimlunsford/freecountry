<?php

declare(strict_types=1);

namespace FreeCountry\Net;

use FreeCountry\Database\Database;
use FreeCountry\Game\Dice;
use FreeCountry\Game\Patrol\LevelUp;
use FreeCountry\Support\Logger;

/**
 * Event posts (section 8 of Phase 5, prompt 1): the game posts on the net for the player when a win
 * crosses a level mark, and when they win a boss run. config/net.php names the kinds and what makes
 * each.
 *
 * Each is written inside the transaction of the win that earns it, with the net last in the lock
 * order: the day, the patrol, the run, the story, the board, then the net. A win happens once, so
 * its post does too: a reload or a resent form is refused before it gets here, and replays, the dev
 * tools' changes to the story and invasion night never win anything.
 *
 * How one is stored: a row of net_posts with its kind in event, the new level for a level-up, and an
 * empty body. Its words come from the content when it shows: pick is a roll of the dice, stored, that
 * picks the line from the kind's list (Content\Lines::pick()), filled with the player's name and the
 * level. A reload shows the same line, and a line added to the list later can show on posts to come.
 *
 * A player with event posts off in player_net gets none. Event posts don't count toward the limits,
 * and they post before the first briefing too.
 */
final class EventPosts
{
    /** The highest pick, the largest number net_posts.pick and any PHP int both hold. */
    public const PICK_MAX = 2147483647;

    public function __construct(
        private readonly Database $db,
        private readonly Posts $posts,
        private readonly NetBook $book,
        private readonly Dice $dice,
        private readonly Logger $logger,
    ) {
    }

    /**
     * A win crossed a level mark: one post with the new level, the level the banner shows. A win
     * that crosses two marks is one level-up, to the higher level, so it posts once.
     */
    public function levelUp(int $playerId, LevelUp $levelUp, \DateTimeImmutable $now): ?int
    {
        $kind = $this->book->levelUp();

        return $kind === null ? null : $this->post($playerId, $kind, $levelUp->to, $now, false);
    }

    /**
     * A boss run won: Bakalar, or City Hall, which frees Columbus, as one post.
     */
    public function runWon(int $playerId, string $runId, \DateTimeImmutable $now): ?int
    {
        $kind = $this->book->runWon($runId);

        return $kind === null ? null : $this->post($playerId, $kind, null, $now, false);
    }

    /**
     * For the dev tools: an event post of any kind for any player, whatever their setting. A level-up
     * shows the level given. It earns nothing, so it is a transaction of its own.
     */
    public function make(int $playerId, EventKind $kind, int $level, \DateTimeImmutable $now): int
    {
        return $this->db->transaction(fn (): int => $this->post($playerId, $kind, $level, $now, true)
            ?? throw new \LogicException('A forced event post always posts.'));
    }

    private function post(int $playerId, EventKind $kind, ?int $level, \DateTimeImmutable $now, bool $force): ?int
    {
        $net = $this->posts->lock($playerId, $now);
        if (!$net->eventPosts && !$force) {
            return null;
        }

        $id = $this->posts->insertEvent(
            $playerId,
            $kind->id,
            $this->dice->roll(0, self::PICK_MAX),
            $kind->when === Moment::LevelUp ? $level : null,
            $now,
        );
        $this->logger->info('Net event post', ['player' => $playerId, 'kind' => $kind->id, 'post' => $id]);

        return $id;
    }
}
