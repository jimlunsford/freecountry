<?php

declare(strict_types=1);

namespace FreeCountry\Game\Town;

use FreeCountry\Database\Database;
use FreeCountry\Game\Heal;
use FreeCountry\Game\HealingRules;
use FreeCountry\Game\Patrol\Patrol;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Support\Logger;

/**
 * The aid station: one heal, to full or as far as the player's supplies reach, at the price in
 * config/balance.php. A full heal costs the same at every level, and a nurse heals more for it.
 * It pays from carried supplies first, then from the stash.
 *
 * A heal runs in one transaction that locks the player's game day, then their patrol, the same
 * order as patrols. Its form carries the supplies, carried and stashed, the page was shown with,
 * and the cost it showed. A form for other supplies is refused, and so is a heal that would now
 * cost more than the page showed, so a double tap or a resent form heals and charges once. A
 * heal can cost less than it showed: health may have come back on its own since the page loaded.
 */
final class AidStation
{
    public function __construct(
        private readonly Database $db,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly Logger $logger,
    ) {
    }

    public function healing(): HealingRules
    {
        return $this->states->healing();
    }

    /**
     * What a heal would do now, with the nurse's bonus for a nurse.
     */
    public function quote(PlayerState $state): Heal
    {
        return $this->healing()->aidStationHeal(
            $state->missingHealth(),
            $state->maxHealth,
            $state->supplies,
            $state->stashed,
            $this->states->rules()->bonuses()->healPercent($state->background()),
        );
    }

    /**
     * Why the player can't heal now, or null when they can.
     */
    public function blocked(PlayerState $state, ?Patrol $latest): ?TownRefusal
    {
        return $this->closed($state, $latest) ?? match (true) {
            $state->health >= $state->maxHealth => TownRefusal::FullHealth,
            $this->quote($state)->health <= 0 => TownRefusal::NotEnoughSupplies,
            default => null,
        };
    }

    /**
     * Heal.
     *
     * @param int $carried The carried supplies the page was shown with.
     * @param int $stashed The stashed supplies the page was shown with.
     * @param int $cost The cost the page showed. The heal never costs more.
     * @throws TownRefused
     */
    public function heal(int $playerId, int $carried, int $stashed, int $cost, \DateTimeImmutable $now): Heal
    {
        return $this->db->transaction(function () use ($playerId, $carried, $stashed, $cost, $now): Heal {
            $state = $this->states->lock($playerId, $now);
            $latest = $this->patrols->lockLatest($playerId);
            $closed = $this->closed($state, $latest);
            if ($closed !== null) {
                throw new TownRefused($closed);
            }
            // A resent form, like a double tap, finds the supplies already spent.
            if ($state->supplies !== $carried || $state->stashed !== $stashed) {
                throw new TownRefused(TownRefusal::HealStale);
            }
            $refusal = $this->blocked($state, $latest);
            if ($refusal !== null) {
                throw new TownRefused($refusal);
            }

            $heal = $this->quote($state);
            if ($heal->cost > $cost) {
                throw new TownRefused(TownRefusal::HealStale);
            }

            $state = $state->with(
                health: $state->health + $heal->health,
                supplies: $state->supplies - $heal->fromCarried,
                stashed: $state->stashed - $heal->fromStash,
            );
            $this->states->save($state, $now);

            // One line for every heal, for balance checks. No names, no emails.
            $this->logger->info('Aid station heal', [
                'player_id' => $playerId,
                'health' => $heal->health,
                'missing' => $heal->missing,
                'cost' => $heal->cost,
                'from_carried' => $heal->fromCarried,
                'from_stash' => $heal->fromStash,
                'health_now' => $state->health,
                'carried_now' => $state->supplies,
                'stashed_now' => $state->stashed,
            ]);

            return $heal;
        });
    }

    /**
     * Why no heal can happen now, whatever the supplies, or null: a fight or an event is open, or
     * the player is out until 0400.
     */
    private function closed(PlayerState $state, ?Patrol $latest): ?TownRefusal
    {
        return match (true) {
            $latest?->status === PatrolStatus::Fight => TownRefusal::FightOpen,
            $latest?->status === PatrolStatus::Event => TownRefusal::EventOpen,
            $state->runOpen => TownRefusal::RunOpen,
            $state->outUntilReset => TownRefusal::OutUntilReset,
            default => null,
        };
    }
}
