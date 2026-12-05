<?php

declare(strict_types=1);

namespace FreeCountry\Game\Board;

use FreeCountry\Database\Database;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Support\Logger;

/**
 * Using a second wind (decision 53): only while out until 0400 after a loss. The player is back on
 * their feet at half of full health and the lock lifts. Carried supplies stay lost. One a game day.
 *
 * It runs in one transaction that locks the player's day, then their patrol, then their board, the
 * order every action locks in. Its form carries the game day and the second winds the page showed,
 * so a double tap, a resent form or a second tab uses nothing twice. A second try on a day one was
 * used, while out again, is refused with its own reason, so the screen can say so.
 */
final class SecondWinds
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
     * Why the player can't use a second wind now, or null when they can.
     */
    public static function blocked(PlayerState $state, PlayerBoard $board): ?SecondWindRefusal
    {
        return match (true) {
            !$state->outUntilReset => SecondWindRefusal::NotOut,
            $board->usedWindToday() => SecondWindRefusal::UsedToday,
            $board->secondWinds < 1 => SecondWindRefusal::NoneHeld,
            default => null,
        };
    }

    /**
     * Use one. $gameDay and $held are what the page showed.
     *
     * @throws SecondWindRefused
     */
    public function use(int $playerId, string $gameDay, int $held, \DateTimeImmutable $now): PlayerState
    {
        return $this->db->transaction(function () use ($playerId, $gameDay, $held, $now): PlayerState {
            $state = $this->states->lock($playerId, $now);
            $latest = $this->patrols->lockLatest($playerId);
            $board = $this->boards->lock($playerId, $state->gameDay, $now);

            // A second try the same day says so, even from an old page. Otherwise a form that doesn't
            // match the page is stale before anything else: a double tap finds the lock lifted by the
            // first tap, and says nothing more.
            $refusal = match (true) {
                $state->outUntilReset && $board->usedWindToday() => SecondWindRefusal::UsedToday,
                $state->gameDay !== $gameDay || $board->secondWinds !== $held => SecondWindRefusal::Stale,
                $latest?->isOpen() ?? false => SecondWindRefusal::NotOut,
                default => self::blocked($state, $board),
            };
            if ($refusal !== null) {
                throw new SecondWindRefused($refusal);
            }

            $health = $this->boards->rules()->windHealth($state->stats->maxHealth);
            $state = $state->with(health: $health, outUntilReset: false);
            $this->states->save($state, $now);
            $board = $board->with(secondWinds: $board->secondWinds - 1, secondWindOn: $state->gameDay);
            $this->boards->saveStanding($board, $now);

            $this->logger->info('Second wind used', [
                'player_id' => $playerId,
                'game_day' => $state->gameDay,
                'health' => $health,
                'second_winds' => $board->secondWinds,
            ]);

            return $state;
        });
    }
}
