<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Database\Database;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Support\Logger;

/**
 * Harlan's briefings (decision 47). A briefing is due once the player has its level and its set,
 * one at a time, in order (StoryRules::dueBriefing()). It must be opened before the next patrol.
 *
 * Opening it is what counts: it is had from then on, its order becomes the current order, and its
 * supply drop is paid into carried supplies, once. Reading its cards changes nothing, so skipping
 * to the last card never costs the drop, and a replay from Harlan's corner pays nothing.
 *
 * Opening one runs in one transaction that locks the player's day, then their patrol, then their
 * story, the order every action locks in. Its form carries the story's serial and the briefing's
 * number, so a double tap, a resent form or a second tab opens nothing twice.
 */
final class Briefings
{
    public function __construct(
        private readonly Database $db,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly Stories $stories,
        private readonly Logger $logger,
    ) {
    }

    public function rules(): StoryRules
    {
        return $this->stories->rules();
    }

    /**
     * Open the briefing that is due, by its number, counting from 1, and pay its drop. Returns the
     * story after it and the supplies the drop paid: all of it, unless the most a player can carry
     * stops it short.
     *
     * @return array{story: PlayerStory, drop: int}
     * @throws StoryRefused
     */
    public function open(int $playerId, int $serial, int $number, \DateTimeImmutable $now): array
    {
        return $this->db->transaction(function () use ($playerId, $serial, $number, $now): array {
            $state = $this->states->lock($playerId, $now);
            $latest = $this->patrols->lockLatest($playerId);
            $story = $this->stories->lock($playerId, $now);
            $rules = $this->rules();

            if ($story->serial !== $serial || $rules->dueBriefing($story, $state->level) !== $number) {
                throw new StoryRefused(StoryRefusal::BriefingStale);
            }
            if ($latest?->status === PatrolStatus::Fight) {
                throw new StoryRefused(StoryRefusal::FightOpen);
            }
            if ($latest?->status === PatrolStatus::Event) {
                throw new StoryRefused(StoryRefusal::EventOpen);
            }
            if ($state->runOpen) {
                throw new StoryRefused(StoryRefusal::RunOpen);
            }

            $drop = min($rules->drop($number), PlayerStates::MAX_SUPPLIES - $state->supplies);
            $this->states->save($state->with(supplies: $state->supplies + $drop), $now);
            $story = $story->with(briefingsHad: $number);
            $this->stories->save($story, $now);

            $this->logger->info('Briefing opened', [
                'player_id' => $playerId,
                'briefing' => $number,
                'level' => $state->level,
                'drop' => $drop,
                'supplies' => $state->supplies + $drop,
            ]);

            return ['story' => $story, 'drop' => $drop];
        });
    }
}
