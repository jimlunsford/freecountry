<?php

declare(strict_types=1);

namespace FreeCountry\Game\Patrol;

use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Game\Board\BoardNews;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\Board\Tally;
use FreeCountry\Game\Board\WindNews;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\Fighter;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\Holdouts;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Dice;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Story\PlayerStory;
use FreeCountry\Game\Story\Stories;
use FreeCountry\Net\EventPosts;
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
 *
 * A win can drop gear: one win in gear.drop_one_in at the risk, from the beaten enemy's side, at
 * the tier for the player's level, a weapon or armor at even odds. The drop waits on the result
 * screen until the player wears it, packs it or leaves it (PlayerGear), and the next patrol waits
 * for that.
 *
 * The story path (StoryRules): no patrol before invasion night, and none while one of Harlan's
 * briefings is due. A patrol's event can be a story event from the open set, at the story's share,
 * in place of a normal event. Making its choice finds it, once, whatever the choice: the player's
 * story is locked after their patrol, and the event noted in player_story_events.
 *
 * A story patrol is stored so the release before can still read the row after a rollback (see
 * migrations/0017_create_player_story.sql): event_id NULL, the story event in story_event under the
 * patrol's serial, and an open story event as "done" with no choice. fromRow() reads it back.
 *
 * Once City Hall is beaten, Columbus is free for the player, and every enemy a patrol meets is a
 * holdout (Holdouts, decisions 63 and 65): weaker, and paying less. The fight is stored as a
 * holdout's, with its numbers, so the release before plays it and pays it as it stands.
 *
 * A boss run (BossRuns) uses a patrol too. No patrol starts while one is open, or while a boss
 * win's gear waits for room in the pack.
 *
 * The safehouse board (Boards) counts every patrol that ends: a fight won, lost or fallen back from,
 * one from an event included, and a patrol that ends as an event. It counts in the same transaction,
 * after the patrol, and pays the jobs it finishes into carried supplies. What it did is stored with
 * the patrol, in the board columns under the patrol's serial (migrations/0018_create_player_board.sql),
 * so the result screen shows it on every reload.
 *
 * A win that crosses a level mark posts the level-up on the radio net (EventPosts), in the same
 * transaction, after the board: the net locks last.
 */
final class Patrols
{
    private const COLUMNS = 'player_id, serial, risk, status, event_id, choice_id, sometimes, fight, xp, supplies, health, level_from, level_to,'
        . ' drop_item, drop_status, story_event, story_serial, board_jobs, board_pay, board_wind, board_serial, started_at, updated_at';

    public function __construct(
        private readonly Database $db,
        private readonly PlayerStates $states,
        private readonly Catalog $catalog,
        private readonly PatrolRules $rules,
        private readonly Combat $combat,
        private readonly Dice $dice,
        private readonly Logger $logger,
        private readonly Stories $stories,
        private readonly Boards $boards,
        private readonly ?Holdouts $holdouts = null,
        private readonly ?EventPosts $eventPosts = null,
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

    public function stories(): Stories
    {
        return $this->stories;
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
    public function blocked(PlayerState $state, ?Patrol $latest, PlayerStory $story): ?Refusal
    {
        return match (true) {
            !$story->nightDone => Refusal::NightFirst,
            $latest?->status === PatrolStatus::Fight => Refusal::FightOpen,
            $latest?->status === PatrolStatus::Event => Refusal::EventOpen,
            $state->runOpen => Refusal::RunOpen,
            $latest !== null && $this->dropWaits($latest) => Refusal::DropWaiting,
            $state->bossGearWaiting => Refusal::BossGearWaiting,
            $this->stories->rules()->dueBriefing($story, $state->level) !== null => Refusal::BriefingWaiting,
            $state->outUntilReset => Refusal::OutUntilReset,
            $state->patrolsLeft <= 0 => Refusal::NoPatrolsLeft,
            $state->health <= 0 => Refusal::NoHealth,
            default => null,
        };
    }

    /**
     * The holdouts' numbers once Columbus is free for the player, or null before.
     */
    private function holdouts(PlayerStory $story): ?Holdouts
    {
        return $this->stories->rules()->freed($story) ? $this->holdouts : null;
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
            $story = $this->stories->lock($playerId, $now);

            if (($latest->serial ?? 0) !== $serial) {
                throw new PatrolRefused(Refusal::PatrolStale);
            }
            $refusal = $this->blocked($state, $latest, $story);
            if ($refusal !== null) {
                throw new PatrolRefused($refusal);
            }

            $state = $state->with(patrolsLeft: $state->patrolsLeft - 1);
            $radio = $state->stats->loadout->kitBonus(KitKind::Radio);
            $chance = $this->stories->rules()->chance($story, $state->level);
            $encounter = $this->rules->encounter($risk, $this->catalog, $this->dice, $radio, $chance);
            $fight = $encounter->enemy === null ? null : $this->combat->start($encounter->enemy, $this->fighter($state), $now->getTimestamp(), $this->holdouts($story));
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
                story: $encounter->story,
            );

            $this->states->save($state, $now);
            $this->store($patrol);
            if ($story->next && $encounter->story) {
                $this->stories->save($story->with(next: false), $now);
            }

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
            $result = $this->rules->choose($choice, $this->dice);
            $story = $this->stories->lock($playerId, $now);
            if ($patrol->story) {
                // Found, whatever the choice and however it ends.
                $story = $this->stories->find($story, $patrol->eventId, $now);
            }

            if ($result->outcome->fight !== null) {
                $fight = $this->combat->start($this->catalog->enemy($result->outcome->fight), $this->fighter($state), $now->getTimestamp(), $this->holdouts($story));
                $next = $this->with($patrol, PatrolStatus::Fight, $now, choiceId: $choiceId, sometimes: $result->sometimes, fight: $fight);
                // Stores the health that came back on its own, which the fight starts with.
                $this->states->save($state, $now);
                $this->store($next);

                return $next;
            }

            $changes = $this->rules->apply($result->outcome, $patrol->risk, $state->health, $state->maxHealth, $state->supplies);
            $state = $state->with(health: $state->health + $changes->health, supplies: $state->supplies + $changes->supplies);
            [$state, $board] = $this->boards->count($state, Tally::event(), $now);
            $next = $this->with($patrol, PatrolStatus::Done, $now, choiceId: $choiceId, sometimes: $result->sometimes, changes: $changes, board: $board);

            $this->states->save($state, $now);
            $this->store($next);
            $this->logFinished($next, $state);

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

            [$status, $changes, $state, $levelUp, $drop] = match ($fight->status) {
                FightStatus::Open => [PatrolStatus::Fight, new Changes(), $state, null, null],
                FightStatus::Won => $this->won($fight, $patrol->risk, $state, $healthChange),
                // A loss takes carried supplies, never gear.
                FightStatus::Lost => [
                    PatrolStatus::Lost,
                    new Changes(0, -$state->supplies, $healthChange),
                    $state->with(health: 0, supplies: 0, outUntilReset: true),
                    null,
                    null,
                ],
                FightStatus::FellBack => [PatrolStatus::FellBack, new Changes(0, 0, $healthChange), $state, null, null],
            };

            $board = BoardNews::none();
            if ($fight->status !== FightStatus::Open) {
                [$state, $board] = $this->boards->count($state, Tally::fight($fight, $this->catalog->enemy($fight->enemyId)), $now);
            }
            if ($levelUp !== null) {
                // The net locks last, after the board.
                $this->eventPosts?->levelUp($playerId, $levelUp, $now);
            }

            $next = $this->with($patrol, $status, $now, fight: $fight, changes: $changes, levelUp: $levelUp, drop: $drop, board: $board);
            $this->states->save($state, $now);
            $this->store($next);
            if (!$next->isOpen()) {
                $this->logFinished($next, $state);
            }

            return $next;
        });
    }

    /**
     * What a win pays, the hunter's bonus included, the level-up when the XP crosses a mark, and the
     * drop, if one falls. A level-up raises full health, and current health by the same amount. A
     * win that crosses two marks is one level-up, to the higher level. The win counts toward the
     * player's record.
     *
     * @return array{PatrolStatus, Changes, PlayerState, LevelUp|null, Drop|null}
     */
    private function won(Fight $fight, Risk $risk, PlayerState $state, int $healthChange): array
    {
        $rules = $this->states->rules();
        $reward = $this->rules->reward($fight->enemy, $risk, $rules->bonuses()->suppliesPercent($state->background()));
        $xp = min(PlayerStates::MAX_XP, $state->xp + $reward->xp);
        $state = $state->with(
            xp: $xp,
            supplies: $state->supplies + $reward->supplies,
            fightsWon: min(PlayerStates::MAX_FIGHTS_WON, $state->fightsWon + 1),
        );

        $level = $rules->levels()->level($xp);
        $levelUp = null;
        if ($level > $state->level) {
            $stats = $this->states->stats($state->playerId, $level, $state->stats->loadout);
            $levelUp = new LevelUp($state->level, $level);
            $state = $state->with(health: min($stats->maxHealth, $state->health + $stats->maxHealth - $state->maxHealth), stats: $stats);
        }

        $drop = $this->drop($fight, $risk, $state);
        if ($state->dropNextWin) {
            $state = $state->with(dropNextWin: false);
        }

        return [PatrolStatus::Won, new Changes($reward->xp, $reward->supplies, $healthChange), $state, $levelUp, $drop];
    }

    /**
     * Whether the patrol's drop waits for the player: a win's drop they haven't worn, packed or left,
     * of an item the game knows. The result screen can't show an item config/gear.php no longer has,
     * so a drop of one never holds up a patrol.
     */
    private function dropWaits(Patrol $patrol): bool
    {
        return $patrol->dropWaiting() && $this->states->armory()->find($patrol->drop->itemId ?? '') !== null;
    }

    /**
     * The gear a win drops, or null. One win in gear.drop_one_in at the risk drops, and every win
     * when the dev tools set the next one to. The drop is the beaten enemy's side's weapon or armor,
     * at even odds, at the tier for the player's level after the win.
     */
    private function drop(Fight $fight, Risk $risk, PlayerState $state): ?Drop
    {
        $armory = $this->states->armory();
        $oneIn = $armory->rules()->dropOneIn($risk);
        if (!$state->dropNextWin && ($oneIn <= 0 || $this->dice->roll(1, $oneIn) !== 1)) {
            return null;
        }

        $slot = $this->dice->one([Slot::Weapon, Slot::Armor]);
        $faction = $this->catalog->enemy($fight->enemyId)->faction;

        return new Drop($armory->drop($faction, $slot, $armory->rules()->tier($state->level))->id);
    }

    /**
     * Store what the player did with the patrol's drop. Only for a patrol from lockLatest(), in the
     * same transaction.
     */
    public function settleDrop(Patrol $patrol, DropStatus $status, \DateTimeImmutable $now): Patrol
    {
        if ($patrol->drop === null) {
            throw new \LogicException('The patrol has no drop.');
        }
        $next = $this->with($patrol, $patrol->status, $now, drop: $patrol->drop->with($status));
        $this->store($next);

        return $next;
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
        ?Drop $drop = null,
        ?BoardNews $board = null,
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
            $drop ?? $patrol->drop,
            $patrol->story,
            $board ?? $patrol->board,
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

    /**
     * Store the patrol. A story patrol keeps event_id NULL and its event in story_event, and an open
     * story event is stored as "done": the release before reads neither (see the class comment). What
     * the patrol did on the board is stored under its serial.
     */
    private function store(Patrol $patrol): void
    {
        $storedStatus = $patrol->story && $patrol->status === PatrolStatus::Event ? PatrolStatus::Done : $patrol->status;
        $board = !$patrol->board->isNothing();
        $this->db->execute(
            'INSERT INTO patrols (' . self::COLUMNS . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE serial = VALUES(serial), risk = VALUES(risk), status = VALUES(status),'
            . ' event_id = VALUES(event_id), choice_id = VALUES(choice_id), sometimes = VALUES(sometimes), fight = VALUES(fight),'
            . ' xp = VALUES(xp), supplies = VALUES(supplies), health = VALUES(health), level_from = VALUES(level_from),'
            . ' level_to = VALUES(level_to), drop_item = VALUES(drop_item), drop_status = VALUES(drop_status),'
            . ' story_event = VALUES(story_event), story_serial = VALUES(story_serial),'
            . ' board_jobs = VALUES(board_jobs), board_pay = VALUES(board_pay), board_wind = VALUES(board_wind), board_serial = VALUES(board_serial),'
            . ' started_at = VALUES(started_at), updated_at = VALUES(updated_at)',
            [
                $patrol->playerId,
                $patrol->serial,
                $patrol->risk->value,
                $storedStatus->value,
                $patrol->story ? null : $patrol->eventId,
                $patrol->choiceId,
                $patrol->sometimes ? 1 : 0,
                $patrol->fight?->toJson(),
                $patrol->changes->xp,
                $patrol->changes->supplies,
                $patrol->changes->health,
                $patrol->levelUp?->from,
                $patrol->levelUp?->to,
                $patrol->drop?->itemId,
                $patrol->drop?->status->value,
                $patrol->story ? $patrol->eventId : null,
                $patrol->story ? $patrol->serial : null,
                $board ? implode(',', $patrol->board->finished) : null,
                $board ? $patrol->board->pay : null,
                $board ? $patrol->board->wind?->value : null,
                $board ? $patrol->serial : null,
                Time::db($patrol->startedAt),
                Time::db($patrol->updatedAt),
            ],
        );
    }

    /**
     * One line in the log for every finished patrol, for balance checks. No names, no emails.
     */
    private function logFinished(Patrol $patrol, PlayerState $state): void
    {
        $this->logger->info('Patrol finished', [
            'player_id' => $patrol->playerId,
            'level' => $state->level,
            'serial' => $patrol->serial,
            'risk' => $patrol->risk->value,
            'event' => $patrol->eventId,
            'story' => $patrol->story,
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
            'first_move' => $patrol->fight?->firstMove,
            'drop' => $patrol->drop?->itemId,
            'fights_won' => $state->fightsWon,
            'board_jobs' => $patrol->board->finished === [] ? null : implode(',', $patrol->board->finished),
            'board_pay' => $patrol->board->pay,
        ]);
    }

    /**
     * The stored row as a patrol. Its story event and its board news count only under the patrol's
     * own serial: the release before leaves those columns behind when it starts a patrol. A story
     * event stored as "done" with no choice yet is still open.
     *
     * @param array<string, mixed> $row
     */
    private static function fromRow(array $row): Patrol
    {
        $risk = Risk::tryFrom(Row::string($row, 'risk'));
        $status = PatrolStatus::tryFrom(Row::string($row, 'status'));
        if ($risk === null || $status === null) {
            throw new \UnexpectedValueException('A stored patrol has an unknown risk or status.');
        }
        $storyEvent = Row::nullableInt($row, 'story_serial') === Row::int($row, 'serial') ? Row::nullableString($row, 'story_event') : null;
        $choiceId = Row::nullableString($row, 'choice_id');
        if ($storyEvent !== null && $status === PatrolStatus::Done && $choiceId === null) {
            $status = PatrolStatus::Event;
        }
        $fight = Row::nullableString($row, 'fight');
        $levelFrom = Row::nullableInt($row, 'level_from');
        $levelTo = Row::nullableInt($row, 'level_to');
        $dropItem = Row::nullableString($row, 'drop_item');
        $dropStatus = DropStatus::tryFrom(Row::nullableString($row, 'drop_status') ?? '');
        $boardJobs = Row::nullableInt($row, 'board_serial') === Row::int($row, 'serial') ? Row::nullableString($row, 'board_jobs') : null;

        return new Patrol(
            Row::int($row, 'player_id'),
            Row::int($row, 'serial'),
            $risk,
            $status,
            $storyEvent ?? Row::nullableString($row, 'event_id'),
            $choiceId,
            Row::int($row, 'sometimes') === 1,
            $fight === null ? null : Fight::fromJson($fight),
            new Changes(Row::int($row, 'xp'), Row::int($row, 'supplies'), Row::int($row, 'health')),
            Row::time($row, 'started_at'),
            Row::time($row, 'updated_at'),
            $levelFrom !== null && $levelTo !== null && $levelTo > $levelFrom ? new LevelUp($levelFrom, $levelTo) : null,
            $dropItem !== null && $dropStatus !== null ? new Drop($dropItem, $dropStatus) : null,
            $storyEvent !== null,
            $boardJobs === null ? BoardNews::none() : new BoardNews(
                $boardJobs === '' ? [] : explode(',', $boardJobs),
                Row::nullableInt($row, 'board_pay') ?? 0,
                WindNews::tryFrom(Row::nullableString($row, 'board_wind') ?? ''),
            ),
        );
    }
}
