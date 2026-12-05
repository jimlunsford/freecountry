<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Database\Database;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Support\Logger;

/**
 * Invasion night (decision 55): the scene cards, the guided fight after card number fight_after,
 * then the rest of the cards. It plays once per player, before the town.
 *
 * The night is a row of steps, one a screen, counting from 0: a step for each card before the
 * fight, one for the fight, and one for each card after it. The last card's button, Report in,
 * ends the night and opens the first set of story events.
 *
 * Every action runs in one transaction that locks the player's story. Every form carries the
 * story's serial, a Next its step and a move its round, so a double tap, a resent form or a second
 * tab changes nothing. The night never touches the player's day: it pays no XP and no supplies,
 * uses no patrol, counts no win and drops no gear.
 */
final class InvasionNight
{
    /**
     * @param int $cards How many scene cards the night has, from the content.
     */
    public function __construct(
        private readonly Database $db,
        private readonly Stories $stories,
        private readonly PlayerStates $states,
        private readonly Catalog $catalog,
        private readonly GuidedFight $fight,
        private readonly int $cards,
        private readonly Logger $logger,
    ) {
        if ($cards <= $fight->plan()->fightAfter) {
            throw new \InvalidArgumentException('Invasion night needs a card after its fight.');
        }
    }

    public function plan(): NightPlan
    {
        return $this->fight->plan();
    }

    public function guidedFight(): GuidedFight
    {
        return $this->fight;
    }

    /**
     * How many steps the night has: one a card, and one the fight.
     */
    public function steps(): int
    {
        return $this->cards + 1;
    }

    /**
     * The step the fight is: right after card number fight_after.
     */
    public function fightStep(): int
    {
        return $this->plan()->fightAfter;
    }

    /**
     * The card a step shows, counting from 0, or null for the fight's step.
     */
    public function card(int $step): ?int
    {
        return match (true) {
            $step < $this->fightStep() => $step,
            $step === $this->fightStep() => null,
            default => min($step, $this->cards) - 1,
        };
    }

    /**
     * True for the last step: its button reports in.
     */
    public function isLast(int $step): bool
    {
        return $step >= $this->cards;
    }

    /**
     * Go on from the step the player's form was for: to the next card, into the fight, or, from the
     * last card, report in.
     *
     * @throws StoryRefused
     */
    public function next(int $playerId, int $serial, int $step, \DateTimeImmutable $now): PlayerStory
    {
        // Read before the lock: the night locks only the story, never the player's day.
        $state = $this->states->current($playerId, $now);

        return $this->db->transaction(function () use ($playerId, $serial, $step, $now, $state): PlayerStory {
            $story = $this->stories->lock($playerId, $now);
            if ($story->nightDone) {
                throw new StoryRefused(StoryRefusal::NightDone);
            }
            if ($story->serial !== $serial || $story->nightStep !== $step) {
                throw new StoryRefused(StoryRefusal::NightStale);
            }
            if ($step === $this->fightStep() && ($story->nightFight === null || $story->nightFight->isOpen())) {
                throw new StoryRefused(StoryRefusal::FightNotOver);
            }

            $next = match (true) {
                $this->isLast($step) => $story->with(nightDone: true),
                $step + 1 === $this->fightStep() => $story->with(nightStep: $step + 1, nightFight: $this->startFight($playerId, $state->level, $state->maxHealth, $now)),
                default => $story->with(nightStep: $step + 1),
            };
            $this->stories->save($next, $now);
            if ($next->nightDone) {
                $this->logger->info('Invasion night done', ['player_id' => $playerId]);
            }

            return $next;
        });
    }

    /**
     * Play a move in the guided fight. Only the move the step asks for plays.
     *
     * @param int $round The round the player's form was for: rounds played so far.
     * @throws StoryRefused
     */
    public function move(int $playerId, int $serial, int $round, Move $move, \DateTimeImmutable $now): PlayerStory
    {
        return $this->db->transaction(function () use ($playerId, $serial, $round, $move, $now): PlayerStory {
            $story = $this->stories->lock($playerId, $now);
            $fight = $story->nightFight;
            if ($story->nightDone) {
                throw new StoryRefused(StoryRefusal::NightDone);
            }
            if ($story->serial !== $serial || $story->nightStep !== $this->fightStep() || $fight === null || !$fight->isOpen() || $fight->round !== $round) {
                throw new StoryRefused(StoryRefusal::NightStale);
            }
            if ($this->fight->asks($fight) !== $move) {
                throw new StoryRefused(StoryRefusal::NotThatMove);
            }

            $next = $story->with(nightFight: $this->fight->play($fight, $move, self::maxHealth($fight), $now->getTimestamp()));
            $this->stories->save($next, $now);

            return $next;
        });
    }

    /**
     * The player's full health in the fight: their health at its contact line, when it started.
     */
    public static function maxHealth(Fight $fight): int
    {
        return $fight->log[0]->hp ?? 0;
    }

    /**
     * The guided fight at its contact line, against the plan's enemy at the player's level. The
     * player's id seeds its lines, so the fight reads the same every time it is played.
     */
    private function startFight(int $playerId, int $level, int $maxHealth, \DateTimeImmutable $now): Fight
    {
        return $this->fight->start($this->catalog->enemy($this->plan()->enemy), $level, $maxHealth, $playerId, $now->getTimestamp());
    }
}
