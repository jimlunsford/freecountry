<?php

declare(strict_types=1);

namespace FreeCountry\Game\Town;

use FreeCountry\Database\Database;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\Board\Tally;
use FreeCountry\Game\Patrol\Patrol;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Support\Logger;

/**
 * The stash in the safehouse: supplies kept safe from a loss. Stash all, stash an amount, or take
 * an amount out. Whole numbers only, never more than the player has, never below 0.
 *
 * The stash works only in town: nothing moves while a fight or an event is open. Each move runs in
 * one transaction that locks the player's game day, then their patrol, then their board, the same
 * order as patrols. Its form carries the supplies, carried and stashed, the page was shown with, and
 * a form for other supplies is refused, so a double tap or a resent form moves supplies once.
 *
 * The board's stash job counts what goes in, and what comes out counts against it until it is done,
 * so moving the same supplies in and out finishes nothing. Paying from the stash at the aid station
 * or at Dutch's doesn't count against it.
 */
final class Stash
{
    public function __construct(
        private readonly Database $db,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly Boards $boards,
        private readonly Logger $logger,
    ) {
    }

    /**
     * Why nothing can move now, or null when it can.
     */
    public function blocked(PlayerState $state, ?Patrol $latest): ?TownRefusal
    {
        return match (true) {
            $latest?->status === PatrolStatus::Fight => TownRefusal::FightOpen,
            $latest?->status === PatrolStatus::Event => TownRefusal::EventOpen,
            $state->runOpen => TownRefusal::RunOpen,
            default => null,
        };
    }

    /**
     * Stash everything carried. Returns the state after the move, and what it did on the board.
     *
     * @param int $carried The carried supplies the page was shown with.
     * @param int $stashed The stashed supplies the page was shown with.
     * @throws TownRefused
     */
    public function stashAll(int $playerId, int $carried, int $stashed, \DateTimeImmutable $now): StashMove
    {
        return $this->move($playerId, $carried, $stashed, 'stash-all', static function (PlayerState $state): int {
            if ($state->supplies <= 0) {
                throw new TownRefused(TownRefusal::NothingToStash);
            }

            return $state->supplies;
        }, $now);
    }

    /**
     * Stash this many carried supplies. Returns the state after the move, and what it did on the board.
     *
     * @throws TownRefused
     */
    public function stash(int $playerId, int $carried, int $stashed, int $amount, \DateTimeImmutable $now): StashMove
    {
        return $this->move($playerId, $carried, $stashed, 'stash', static function (PlayerState $state) use ($amount): int {
            return match (true) {
                $amount < 1 => throw new TownRefused(TownRefusal::NotAnAmount),
                $state->supplies <= 0 => throw new TownRefused(TownRefusal::NothingToStash),
                $amount > $state->supplies => throw new TownRefused(TownRefusal::MoreThanCarried),
                default => $amount,
            };
        }, $now);
    }

    /**
     * Take this many supplies out of the stash, to carry. Returns the state after the move, and what
     * it did on the board.
     *
     * @throws TownRefused
     */
    public function takeOut(int $playerId, int $carried, int $stashed, int $amount, \DateTimeImmutable $now): StashMove
    {
        return $this->move($playerId, $carried, $stashed, 'take-out', static function (PlayerState $state) use ($amount): int {
            return match (true) {
                $amount < 1 => throw new TownRefused(TownRefusal::NotAnAmount),
                $state->stashed <= 0 => throw new TownRefused(TownRefusal::NothingStashed),
                $amount > $state->stashed => throw new TownRefused(TownRefusal::MoreThanStashed),
                default => -$amount,
            };
        }, $now);
    }

    /**
     * Lock, check and move. The amount closure returns the supplies to move into the stash, or
     * below 0 to take out, and throws TownRefused to refuse.
     *
     * @param \Closure(PlayerState): int $amount
     * @throws TownRefused
     */
    private function move(int $playerId, int $carried, int $stashed, string $kind, \Closure $amount, \DateTimeImmutable $now): StashMove
    {
        return $this->db->transaction(function () use ($playerId, $carried, $stashed, $kind, $amount, $now): StashMove {
            $state = $this->states->lock($playerId, $now);
            $refusal = $this->blocked($state, $this->patrols->lockLatest($playerId));
            if ($refusal !== null) {
                throw new TownRefused($refusal);
            }

            // A resent form, like a double tap, finds the supplies already moved.
            if ($state->supplies !== $carried || $state->stashed !== $stashed) {
                throw new TownRefused(TownRefusal::StashStale);
            }
            $moved = $amount($state);
            if ($state->stashed + $moved > PlayerStates::MAX_SUPPLIES || $state->supplies - $moved > PlayerStates::MAX_SUPPLIES) {
                throw new TownRefused(TownRefusal::TooMuch);
            }

            $state = $state->with(supplies: $state->supplies - $moved, stashed: $state->stashed + $moved);
            [$state, $board] = $this->boards->count($state, Tally::stash($moved), $now);
            $this->states->save($state, $now);

            // One line for every move, for balance checks. No names, no emails.
            $this->logger->info('Stash', [
                'player_id' => $playerId,
                'action' => $kind,
                'supplies' => abs($moved),
                'carried_now' => $state->supplies,
                'stashed_now' => $state->stashed,
            ]);

            return new StashMove($state, $board);
        });
    }
}
