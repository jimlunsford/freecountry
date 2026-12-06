<?php

declare(strict_types=1);

namespace FreeCountry\Game\Board;

use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\LogLine;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Enemy;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Role;

/**
 * What one action did that the board's jobs can count: a fight that ended, a patrol that ended as an
 * event, or supplies stashed or taken out. Each job takes what it counts from it (Job::gain()).
 */
final class Tally
{
    /**
     * @param bool $won The fight was won.
     * @param Role|null $role The fight's enemy's role.
     * @param Faction|null $side The fight's enemy's side.
     * @param bool $bandaged The player used a Bandage in the fight. One with no supplies for it
     *     uses nothing.
     * @param bool $triedFallBack The player tried to fall back in the fight, and got away or not.
     * @param int $aimedHits Aimed shots that hit.
     * @param int $steadyHits Steady shots that hit: an Attack set up by Take cover.
     * @param int $events Patrols that ended as an event.
     * @param int $stashed Supplies stashed, or taken out of the stash when below 0.
     */
    public function __construct(
        public readonly bool $won = false,
        public readonly ?Role $role = null,
        public readonly ?Faction $side = null,
        public readonly bool $bandaged = false,
        public readonly bool $triedFallBack = false,
        public readonly int $aimedHits = 0,
        public readonly int $steadyHits = 0,
        public readonly int $events = 0,
        public readonly int $stashed = 0,
    ) {
    }

    /**
     * A fight that has ended, read from its log. A steady shot logs like a plain one, so the log is
     * read the way the fight played it (decision 46): Aim and Take cover set up the next Attack, a new
     * setup replaces the old one, an Attack spends it, and a Bandage or a try at Fall back loses it.
     */
    /**
     * What a fight did. A boss has no role or side, so its fight counts only toward jobs that ask
     * for neither: pass no enemy.
     */
    public static function fight(Fight $fight, ?Enemy $enemy): self
    {
        $setup = Setup::None;
        $bandaged = false;
        $triedFallBack = false;
        $aimedHits = 0;
        $steadyHits = 0;
        foreach ($fight->log as $entry) {
            switch ($entry->line) {
                case LogLine::Aim:
                    $setup = Setup::Aimed;
                    break;
                case LogLine::TakeCover:
                    $setup = Setup::Steady;
                    break;
                case LogLine::AimedShotHit:
                    $aimedHits++;
                    $setup = Setup::None;
                    break;
                case LogLine::AttackHit:
                    if ($setup === Setup::Steady) {
                        $steadyHits++;
                    }
                    $setup = Setup::None;
                    break;
                case LogLine::AttackMiss:
                case LogLine::AimedShotMiss:
                case LogLine::BandageEmpty:
                    $setup = Setup::None;
                    break;
                case LogLine::Bandage:
                    $bandaged = true;
                    $setup = Setup::None;
                    break;
                case LogLine::FallBack:
                case LogLine::FallBackCaught:
                    $triedFallBack = true;
                    $setup = Setup::None;
                    break;
                default:
                    break;
            }
        }

        return new self(
            $fight->status === FightStatus::Won,
            $enemy?->role,
            $enemy?->faction,
            $bandaged,
            $triedFallBack,
            $aimedHits,
            $steadyHits,
        );
    }

    /**
     * A patrol that ended as an event, not a fight.
     */
    public static function event(): self
    {
        return new self(events: 1);
    }

    /**
     * Supplies moved into the stash, or out of it when below 0.
     */
    public static function stash(int $supplies): self
    {
        return new self(stashed: $supplies);
    }
}
