<?php

declare(strict_types=1);

namespace FreeCountry\Game\Board;

use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\Setup;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Role;

/**
 * A job on the safehouse board, as config/story.php records it: its kind and what it counts. Its
 * count and pay are in config/balance.php (BoardRules). No words: its lines are in
 * dialogue/bounties.json, under its id with underscores for hyphens.
 */
final class Job
{
    /** The moves a wins job can be without. */
    private const WITHOUT = [Move::Bandage, Move::FallBack];

    /** The setups a hits job can ask for. */
    private const SETUPS = [Setup::Aimed, Setup::Steady];

    /**
     * @param Role|null $role Only wins over this role count. Null: any role.
     * @param list<Faction> $sides Only wins over these sides count. Empty: any side.
     * @param Move|null $without Only wins in fights where the player never used this move count.
     * @param Setup|null $setup The setup a hits job counts hits with.
     */
    public function __construct(
        public readonly string $id,
        public readonly JobKind $kind,
        public readonly ?Role $role = null,
        public readonly array $sides = [],
        public readonly ?Move $without = null,
        public readonly ?Setup $setup = null,
    ) {
    }

    /**
     * Read one job from the bounties in config/story.php. Every problem is added to $problems.
     *
     * @param list<string> $problems
     */
    public static function from(string $id, mixed $data, string $where, array &$problems): ?self
    {
        $at = sprintf('%s: bounties.%s', $where, $id);
        $kind = is_array($data) && is_string($data['kind'] ?? null) ? JobKind::tryFrom($data['kind']) : null;
        if (!is_array($data) || $kind === null) {
            $problems[] = sprintf('%s needs a kind: %s.', $at, implode(', ', array_map(static fn (JobKind $kind): string => $kind->value, JobKind::cases())));

            return null;
        }

        $before = count($problems);
        $extra = array_diff(array_map('strval', array_keys($data)), ['kind', ...$kind->keys()]);
        if ($extra !== []) {
            $problems[] = sprintf('%s: %s jobs have no %s.', $at, $kind->value, implode(' or ', $extra));
        }

        $role = null;
        if (array_key_exists('role', $data)) {
            $role = is_string($data['role']) ? Role::tryFrom($data['role']) : null;
            if ($role === null) {
                $problems[] = sprintf('%s: role must be one of %s.', $at, implode(', ', array_map(static fn (Role $role): string => $role->value, Role::cases())));
            }
        }

        $sides = [];
        if (array_key_exists('sides', $data)) {
            $sides = self::sidesFrom($data['sides'], $at, $problems);
        }

        $without = null;
        if (array_key_exists('without', $data)) {
            $without = is_string($data['without']) ? Move::tryFrom($data['without']) : null;
            if ($without === null || !in_array($without, self::WITHOUT, true)) {
                $problems[] = sprintf('%s: without must be %s.', $at, implode(' or ', array_map(static fn (Move $move): string => $move->value, self::WITHOUT)));
                $without = null;
            }
        }

        $setup = null;
        if ($kind === JobKind::Hits) {
            $setup = is_string($data['setup'] ?? null) ? Setup::tryFrom($data['setup']) : null;
            if ($setup === null || !in_array($setup, self::SETUPS, true)) {
                $problems[] = sprintf('%s: setup must be %s.', $at, implode(' or ', array_map(static fn (Setup $setup): string => $setup->value, self::SETUPS)));
                $setup = null;
            }
        }

        return count($problems) === $before ? new self($id, $kind, $role, $sides, $without, $setup) : null;
    }

    /**
     * What a tally adds to this job's progress. A take-out from the stash takes away from a stash
     * job's.
     */
    public function gain(Tally $tally): int
    {
        return match ($this->kind) {
            JobKind::Wins => $this->countsWin($tally) ? 1 : 0,
            JobKind::Hits => $this->setup === Setup::Aimed ? $tally->aimedHits : ($this->setup === Setup::Steady ? $tally->steadyHits : 0),
            JobKind::Events => $tally->events,
            JobKind::Stash => $tally->stashed,
        };
    }

    private function countsWin(Tally $tally): bool
    {
        return $tally->won
            && ($this->role === null || $this->role === $tally->role)
            && ($this->sides === [] || in_array($tally->side, $this->sides, true))
            && !($this->without === Move::Bandage && $tally->bandaged)
            && !($this->without === Move::FallBack && $tally->triedFallBack);
    }

    /**
     * @param list<string> $problems
     * @return list<Faction>
     */
    private static function sidesFrom(mixed $data, string $at, array &$problems): array
    {
        if (!is_array($data) || $data === [] || !array_is_list($data)) {
            $problems[] = sprintf('%s: sides must be a list of faction ids.', $at);

            return [];
        }

        $sides = [];
        foreach ($data as $id) {
            $side = is_string($id) ? Faction::tryFrom($id) : null;
            if ($side === null) {
                $problems[] = sprintf('%s: sides holds "%s", which is not a faction: %s.', $at, is_string($id) ? $id : gettype($id), implode(', ', array_map(static fn (Faction $faction): string => $faction->value, Faction::cases())));
            } elseif (in_array($side, $sides, true)) {
                $problems[] = sprintf('%s: sides holds %s twice.', $at, $side->value);
            } else {
                $sides[] = $side;
            }
        }

        return $sides;
    }
}
