<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Dice;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Support\Logger;
use FreeCountry\Support\Time;

/**
 * Patrols: start one, make an event's choice, play a fight's moves. Each player's latest patrol
 * lives in the patrols table, so a reload shows the same patrol and the same fight.
 *
 * Every action runs in one transaction that first locks the player's game day, then their
 * patrol. Two requests for the same player wait for each other, so a double tap or a second tab
 * can't play anything twice. Every form carries the patrol's serial, and a move's form the
 * fight's round too: a form for anything but the patrol and round as they stand now is refused,
 * and nothing changes. Nothing the player sends sets an outcome: the dice do.
 */
final class Patrols
{
    private const COLUMNS = 'player_id, serial, risk, status, event_id, choice_id, sometimes, fight, xp, supplies, health, level_from, level_to,'
        . ' started_at, updated_at';

    public function __construct(
        private readonly Database $db,
        private readonly PlayerStates $states,
        private readonly Catalog $catalog,
        private readonly PatrolRules $rules,
        private readonly Combat $combat,
        private readonly Dice $dice,
        private readonly Logger $logger,
    ) {
    }

    public function rules(): PatrolRules
    {
        return $this->rules;
    }

    public function combat(): Combat
    {
        return $this->combat;
    }

    public function catalog(): Catalog
    {
        return $this->catalog;
    }

    /**
     * The player's latest patrol, open or over, or null before their first.
     */
    public function latest(int $playerId): ?Patrol
    {
        $row = $this->db->fetchOne('SELECT ' . self::COLUMNS . ' FROM patrols WHERE player_id = ?', [$playerId]);

        return $row === null ? null : self::fromRow($row);
    }

    /**
     * Why the player can't start a patrol now, or null when they can.
     */
    public function blocked(PlayerState $state, ?Patrol $latest): ?Refusal
    {
        return match (true) {
            $latest?->status === PatrolStatus::Fight => Refusal::FightOpen,
            $latest?->status === PatrolStatus::Event => Refusal::EventOpen,
            $state->outUntilReset => Refusal::OutUntilReset,
            $state->patrolsLeft <= 0 => Refusal::NoPatrolsLeft,
            $state->health <= 0 => Refusal::NoHealth,
            default => null,
        };
    }

    /**
     * The player's side of a fight, from their game day.
     */
    public function fighter(PlayerState $state): Fighter
    {
        return $state->fighter();
    }

    /**
     * Start a patrol. It uses one of the day's patrols, whatever it runs into.
     *
     * @param int $serial The serial of the latest patrol the player's form knew about, 0 before
     *     their first.
     * @throws PatrolRefused
     */
    public function start(int $playerId, int $serial, Risk $risk, \DateTimeImmutable $now): Patrol
    {
        return $this->db->transaction(function () use ($playerId, $serial, $risk, $now): Patrol {
            $state = $this->states->lock($playerId, $now);
            $latest = $this->lockLatest($playerId);

            if (($latest->serial ?? 0) !== $serial) {
                throw new PatrolRefused(Refusal::PatrolStale);
            }
            $refusal = $this->blocked($state, $latest);
            if ($refusal !== null) {
                throw new PatrolRefused($refusal);
            }

            $state = $state->with(patrolsLeft: $state->patrolsLeft - 1);
            $encounter = $this->rules->encounter($risk, $this->catalog, $this->dice);
            $fight = $encounter->enemy === null ? null : $this->combat->start($encounter->enemy, $this->fighter($state), $now->getTimestamp());
            $patrol = new Patrol(
                $playerId,
                $serial + 1,
                $risk,
                $fight === null ? PatrolStatus::Event : PatrolStatus::Fight,
                $encounter->event?->id,
                null,
                false,
                $fight,
                new Changes(),
                $now,
                $now,
            );

            $this->states->save($state, $now);
            $this->store($patrol);

            return $patrol;
        });
    }

    /**
     * Make the open event's choice. A choice that turns into a fight starts it at once, at the
     * patrol's risk.
     *
     * @throws PatrolRefused
     */
    public function choose(int $playerId, int $serial, string $choiceId, \DateTimeImmutable $now): Patrol
    {
        return $this->db->transaction(function () use ($playerId, $serial, $choiceId, $now): Patrol {
            $state = $this->states->lock($playerId, $now);
            $patrol = $this->lockLatest($playerId);
            if ($patrol === null || $patrol->serial !== $serial || $patrol->status !== PatrolStatus::Event || $patrol->eventId === null) {
                throw new PatrolRefused(Refusal::ChoiceStale);
            }

            $choice = $this->catalog->event($patrol->eventId)->choice($choiceId) ?? throw new PatrolRefused(Refusal::NotAChoice);
            $result = $this->rules->choose($choice, $this->dice, $this->states->rules()->bonuses()->spotPercent($state->background()));

            if ($result->outcome->fight !== null) {
                $fight = $this->combat->start($this->catalog->enemy($result->outcome->fight), $this->fighter($state), $now->getTimestamp());
                $next = $this->with($patrol, PatrolStatus::Fight, $now, choiceId: $choiceId, sometimes: $result->sometimes, fight: $fight);
                // Stores the health that came back on its own, which the fight starts with.
                $this->states->save($state, $now);
                $this->store($next);

                return $next;
            }

            $changes = $this->rules->apply($result->outcome, $patrol->risk, $state->health, $state->maxHealth, $state->supplies);
            $state = $state->with(health: $state->health + $changes->health, supplies: $state->supplies + $changes->supplies);
            $next = $this->with($patrol, PatrolStatus::Done, $now, choiceId: $choiceId, sometimes: $result->sometimes, changes: $changes);

            $this->states->save($state, $now);
            $this->store($next);
            $this->logFinished($next, $state, $result->spotted);

            return $next;
        });
    }

    /**
     * Play a move in the open fight.
     *
     * @param int $round The round the player's form was for: rounds played so far.
     * @throws PatrolRefused
     */
    public function move(int $playerId, int $serial, int $round, Move $move, \DateTimeImmutable $now): Patrol
    {
        return $this->db->transaction(function () use ($playerId, $serial, $round, $move, $now): Patrol {
            $state = $this->states->lock($playerId, $now);
            $patrol = $this->lockLatest($playerId);
            $fight = $patrol?->fight;
            if ($patrol === null || $fight === null || $patrol->serial !== $serial || $patrol->status !== PatrolStatus::Fight || $fight->round !== $round) {
                throw new PatrolRefused(Refusal::MoveStale);
            }

            $fighter = $this->fighter($state);
            if (!$this->combat->allows($fight, $move, $fighter)) {
                throw new PatrolRefused(Refusal::MoveNotAllowed);
            }

            $result = $this->combat->play($fight, $move, $fighter, $now->getTimestamp());
            $fight = $result->fight;
            $state = $state->with(health: $result->player->health, supplies: $result->player->supplies);
            $healthChange = $state->health - self::healthAtStart($fight);

            [$status, $changes, $state, $levelUp] = match ($fight->status) {
                FightStatus::Open => [PatrolStatus::Fight, new Changes(), $state, null],
                FightStatus::Won => $this->won($fight, $patrol->risk, $state, $healthChange),
                FightStatus::Lost => [
                    PatrolStatus::Lost,
                    new Changes(0, -$state->supplies, $healthChange),
                    $state->with(health: 0, supplies: 0, outUntilReset: true),
                    null,
                ],
                FightStatus::FellBack => [PatrolStatus::FellBack, new Changes(0, 0, $healthChange), $state, null],
            };

            $next = $this->with($patrol, $status, $now, fight: $fight, changes: $changes, levelUp: $levelUp);
            $this->states->save($state, $now);
            $this->store($next);
            if (!$next->isOpen()) {
                $this->logFinished($next, $state);
            }

            return $next;
        });
    }

    /**
     * What a win pays, the hunter's bonus included, and the level-up when the XP crosses a mark.
     * A level-up raises full health, and current health by the same amount. A win that crosses two
     * marks is one level-up, to the higher level.
     *
     * @return array{PatrolStatus, Changes, PlayerState, LevelUp|null}
     */
    private function won(Fight $fight, Risk $risk, PlayerState $state, int $healthChange): array
    {
        $rules = $this->states->rules();
        $reward = $this->rules->reward($fight->enemy, $risk, $rules->bonuses()->suppliesPercent($state->background()));
        $xp = min(PlayerStates::MAX_XP, $state->xp + $reward->xp);
        $state = $state->with(xp: $xp, supplies: $state->supplies + $reward->supplies);

        $level = $rules->levels()->level($xp);
        $levelUp = null;
        if ($level > $state->level) {
            $stats = $this->states->stats($state->playerId, $level);
            $levelUp = new LevelUp($state->level, $level);
            $state = $state->with(health: min($stats->maxHealth, $state->health + $stats->maxHealth - $state->maxHealth), stats: $stats);
        }

        return [PatrolStatus::Won, new Changes($reward->xp, $reward->supplies, $healthChange), $state, $levelUp];
    }

    /**
     * The player's health when the fight started, from its contact line.
     */
    private static function healthAtStart(Fight $fight): int
    {
        return $fight->log[0]->hp ?? 0;
    }

    private function with(
        Patrol $patrol,
        PatrolStatus $status,
        \DateTimeImmutable $now,
        ?string $choiceId = null,
        ?bool $sometimes = null,
        ?Fight $fight = null,
        ?Changes $changes = null,
        ?LevelUp $levelUp = null,
    ): Patrol {
        return new Patrol(
            $patrol->playerId,
            $patrol->serial,
            $patrol->risk,
            $status,
            $patrol->eventId,
            $choiceId ?? $patrol->choiceId,
            $sometimes ?? $patrol->sometimes,
            $fight ?? $patrol->fight,
            $changes ?? $patrol->changes,
            $patrol->startedAt,
            $now,
            $levelUp ?? $patrol->levelUp,
        );
    }

    /**
     * The player's latest patrol, locked until the transaction ends. Lock the player's game day
     * first (PlayerStates::lock()), the order every action locks them in.
     */
    public function lockLatest(int $playerId): ?Patrol
    {
        $row = $this->db->fetchOne('SELECT ' . self::COLUMNS . ' FROM patrols WHERE player_id = ? FOR UPDATE', [$playerId]);

        return $row === null ? null : self::fromRow($row);
    }

    private function store(Patrol $patrol): void
    {
        $this->db->execute(
            'INSERT INTO patrols (' . self::COLUMNS . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE serial = VALUES(serial), risk = VALUES(risk), status = VALUES(status),'
            . ' event_id = VALUES(event_id), choice_id = VALUES(choice_id), sometimes = VALUES(sometimes), fight = VALUES(fight),'
            . ' xp = VALUES(xp), supplies = VALUES(supplies), health = VALUES(health), level_from = VALUES(level_from),'
            . ' level_to = VALUES(level_to), started_at = VALUES(started_at), updated_at = VALUES(updated_at)',
            [
                $patrol->playerId,
                $patrol->serial,
                $patrol->risk->value,
                $patrol->status->value,
                $patrol->eventId,
                $patrol->choiceId,
                $patrol->sometimes ? 1 : 0,
                $patrol->fight?->toJson(),
                $patrol->changes->xp,
                $patrol->changes->supplies,
                $patrol->changes->health,
                $patrol->levelUp?->from,
                $patrol->levelUp?->to,
                Time::db($patrol->startedAt),
                Time::db($patrol->updatedAt),
            ],
        );
    }

    /**
     * One line in the log for every finished patrol, for balance checks. No names, no emails.
     *
     * @param bool $spotted True when a cop spotted an ambush in the event.
     */
    private function logFinished(Patrol $patrol, PlayerState $state, bool $spotted = false): void
    {
        $this->logger->info('Patrol finished', [
            'player_id' => $patrol->playerId,
            'level' => $state->level,
            'serial' => $patrol->serial,
            'risk' => $patrol->risk->value,
            'event' => $patrol->eventId,
            'choice' => $patrol->choiceId,
            'enemy' => $patrol->fight?->enemyId,
            'result' => $patrol->status->value,
            'rounds' => $patrol->fight?->round,
            'xp' => $patrol->changes->xp,
            'supplies' => $patrol->changes->supplies,
            'health' => $patrol->changes->health,
            'health_left' => $state->health,
            'patrols_left' => $state->patrolsLeft,
            'level_up' => $patrol->levelUp?->to,
            'spotted' => $spotted,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function fromRow(array $row): Patrol
    {
        $risk = Risk::tryFrom(Row::string($row, 'risk'));
        $status = PatrolStatus::tryFrom(Row::string($row, 'status'));
        if ($risk === null || $status === null) {
            throw new \UnexpectedValueException('A stored patrol has an unknown risk or status.');
        }
        $fight = Row::nullableString($row, 'fight');
        $levelFrom = Row::nullableInt($row, 'level_from');
        $levelTo = Row::nullableInt($row, 'level_to');

        return new Patrol(
            Row::int($row, 'player_id'),
            Row::int($row, 'serial'),
            $risk,
            $status,
            Row::nullableString($row, 'event_id'),
            Row::nullableString($row, 'choice_id'),
            Row::int($row, 'sometimes') === 1,
            $fight === null ? null : Fight::fromJson($fight),
            new Changes(Row::int($row, 'xp'), Row::int($row, 'supplies'), Row::int($row, 'health')),
            Row::time($row, 'started_at'),
            Row::time($row, 'updated_at'),
            $levelFrom !== null && $levelTo !== null && $levelTo > $levelFrom ? new LevelUp($levelFrom, $levelTo) : null,
        );
    }
}
