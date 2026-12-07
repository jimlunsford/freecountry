<?php

declare(strict_types=1);

namespace FreeCountry\Game\Story;

use FreeCountry\Database\Database;
use FreeCountry\Database\Row;
use FreeCountry\Game\Board\BoardNews;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\Board\Tally;
use FreeCountry\Game\Board\WindNews;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\Fight;
use FreeCountry\Game\Combat\FightStatus;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Gear\OwnedItem;
use FreeCountry\Game\Patrol\Changes;
use FreeCountry\Game\Patrol\Drop;
use FreeCountry\Game\Patrol\DropStatus;
use FreeCountry\Game\Patrol\LevelUp;
use FreeCountry\Game\Patrol\Patrol;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Net\EventPosts;
use FreeCountry\Support\Logger;
use FreeCountry\Support\Time;

/**
 * The boss runs (decisions 48, 49 and 62 to 64): start one, move through its cards, play its fights,
 * and take the boss gear a win gives. Each player's run lives in player_runs, one row a player, so a
 * reload shows the same step and the same fight.
 *
 * Bakalar opens with the last briefing, and City Hall at story.city_hall_level once Bakalar is beaten
 * and the last set is found (StoryRules::runWaits()). The town shows one boss button at a time, and a
 * beaten boss can't be fought again. A run uses one of the day's patrols, at any time of day. It can't
 * start while a fight, an event, a drop, a briefing, boss gear or another run waits, while the player
 * is out until 0400, or with no patrols or health left.
 *
 * A run is a row of steps (BossRun): its cards, one a screen, with each fight right after the card it
 * follows. The guards are their enemies grown to the player's level, as on patrol, at the run's guard
 * share (decision 66). The boss has its own numbers (BossRules) and its signature move. Health
 * carries from fight to fight, Bandages work and cost supplies, and Fall back is off. Fight it out
 * works against the guards and is off against the boss (decision 67): a move of it there is refused
 * like Fall back, and changes nothing. Every finished fight counts on the safehouse board. Natural
 * healing adds nothing while a run is open, and the aid station, the stash, gear and the shop wait
 * for it (PlayerState::$runOpen).
 *
 * A run ends only in a win or a loss. A loss anywhere is the usual loss: health to 0, carried supplies
 * gone, out until 0400. The next try starts from the first card. The boss going down is the win, in
 * the same transaction, once: the boss's XP and supplies, with the hunter's share, the level-up if it
 * crosses a mark, the boss gear into the pack, or waiting while the pack is full, a second wind
 * (Boards::windFromBoss()), and the boss's flag: "Bakalar beaten" opens the last set, and City Hall
 * beaten frees Columbus. The level-up and the win post on the radio net (EventPosts), the net locked
 * last. A reload or a replay pays nothing and posts nothing.
 *
 * Every action runs in one transaction. It locks the player's day first (PlayerStates::lock(), which
 * locks their patrols, their run and their gear with it), then their latest patrol, their run, their
 * story and their board, the order every action locks them in.
 * Every run form carries the run's serial, which every action moves on, and a move's form the round
 * too, so a reload, a double tap, a resent form or a second tab changes nothing.
 */
final class BossRuns
{
    private const COLUMNS = 'player_id, run_id, serial, status, step, fight, next_signature, xp, supplies, level_from, level_to,'
        . ' gear_item, gear_status, wind, board_jobs, board_pay, board_wind, started_at, updated_at';

    public function __construct(
        private readonly Database $db,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly Stories $stories,
        private readonly Boards $boards,
        private readonly BossRules $bosses,
        private readonly Catalog $catalog,
        private readonly Combat $combat,
        private readonly Logger $logger,
        private readonly ?EventPosts $eventPosts = null,
    ) {
    }

    public function rules(): StoryRules
    {
        return $this->stories->rules();
    }

    public function bosses(): BossRules
    {
        return $this->bosses;
    }

    public function stories(): Stories
    {
        return $this->stories;
    }

    public function combat(): Combat
    {
        return $this->combat;
    }

    /**
     * A run by its id in config/story.php.
     */
    public function run(string $runId): ?BossRun
    {
        return $this->rules()->book()->runs[$runId] ?? null;
    }

    /**
     * The player's run as it stands: the one they are on or played last, or null before their first.
     */
    public function current(int $playerId): ?PlayerRun
    {
        $row = $this->db->fetchOne('SELECT ' . self::COLUMNS . ' FROM player_runs WHERE player_id = ?', [$playerId]);

        return $row === null ? null : self::fromRow($row);
    }

    /**
     * Why the player can't start $run now, or null when they can.
     */
    public function blocked(PlayerState $state, ?Patrol $latest, PlayerStory $story, ?PlayerRun $current, BossRun $run): ?RunRefusal
    {
        $rules = $this->rules();

        return match (true) {
            !$story->nightDone => RunRefusal::NightFirst,
            $rules->beaten($story, $run) => RunRefusal::Beaten,
            $rules->townRun($story)?->id !== $run->id, $rules->runWaits($story, $state->level, $run) !== [] => RunRefusal::NotOpen,
            $current !== null && $current->isOpen() => RunRefusal::RunOpen,
            $current !== null && $current->gearWaiting() => RunRefusal::GearWaiting,
            $latest?->status === PatrolStatus::Fight => RunRefusal::FightOpen,
            $latest?->status === PatrolStatus::Event => RunRefusal::EventOpen,
            $latest !== null && $latest->dropWaiting() && $this->states->armory()->find($latest->drop->itemId ?? '') !== null => RunRefusal::DropWaiting,
            $rules->dueBriefing($story, $state->level) !== null => RunRefusal::BriefingWaiting,
            $state->outUntilReset => RunRefusal::OutUntilReset,
            $state->patrolsLeft <= 0 => RunRefusal::NoPatrolsLeft,
            $state->health <= 0 => RunRefusal::NoHealth,
            default => null,
        };
    }

    /**
     * Start a run, on its first card. It uses one of the day's patrols.
     *
     * @param int $serial The serial of the run the player's form knew about, 0 before their first.
     * @throws RunRefused
     */
    public function start(int $playerId, int $serial, string $runId, \DateTimeImmutable $now): PlayerRun
    {
        return $this->db->transaction(function () use ($playerId, $serial, $runId, $now): PlayerRun {
            $state = $this->states->lock($playerId, $now);
            $latest = $this->patrols->lockLatest($playerId);
            $current = $this->lock($playerId);
            $story = $this->stories->lock($playerId, $now);

            if (($current->serial ?? 0) !== $serial) {
                throw new RunRefused(RunRefusal::RunStale);
            }
            $run = $this->run($runId) ?? throw new RunRefused(RunRefusal::NotOpen);
            $refusal = $this->blocked($state, $latest, $story, $current, $run);
            if ($refusal !== null) {
                throw new RunRefused($refusal);
            }

            $state = $state->with(patrolsLeft: $state->patrolsLeft - 1);
            $next = PlayerRun::start($playerId, $run->id, $serial + 1, $now);
            $this->states->save($state, $now);
            $this->store($next);
            $this->logger->info('Run started', [
                'player_id' => $playerId,
                'level' => $state->level,
                'run' => $run->id,
                'serial' => $next->serial,
                'health' => $state->health,
                'supplies' => $state->supplies,
            ]);

            return $next;
        });
    }

    /**
     * Next: from a card, or from a guard fight once it is won, on to the run's next step. A fight
     * that comes next starts at once.
     *
     * @param int $step The step the player's form was for.
     * @throws RunRefused
     */
    public function next(int $playerId, int $serial, int $step, \DateTimeImmutable $now): PlayerRun
    {
        return $this->db->transaction(function () use ($playerId, $serial, $step, $now): PlayerRun {
            $state = $this->states->lock($playerId, $now);
            $this->patrols->lockLatest($playerId);
            $current = $this->lock($playerId);
            if ($current === null || !$current->isOpen() || $current->serial !== $serial || $current->step !== $step) {
                throw new RunRefused(RunRefusal::RunStale);
            }
            if ($current->fight !== null && $current->fight->status !== FightStatus::Won) {
                throw new RunRefused(RunRefusal::RunStale);
            }
            $run = $this->mustRun($current);
            $this->stories->lock($playerId, $now);

            $to = $step + 1;
            if ($to >= $run->steps()) {
                throw new RunRefused(RunRefusal::RunStale);
            }
            $fight = $run->fightAt($to);
            $nextSignature = $current->nextSignature;
            $started = null;
            if ($fight !== null) {
                $started = $this->startFight($run, $fight, $state, $nextSignature, $now);
                $nextSignature = $nextSignature && !$run->isBoss($fight);
            }
            $next = $current->with($now, serial: $serial + 1, step: $to, fight: $started ?? false, nextSignature: $nextSignature, board: BoardNews::none());
            $this->store($next);

            return $next;
        });
    }

    /**
     * Play a move in the run's open fight. A loss ends the run, and the boss going down wins it.
     *
     * @param int $round The round the player's form was for: rounds played so far.
     * @throws RunRefused
     */
    public function move(int $playerId, int $serial, int $round, Move $move, \DateTimeImmutable $now): PlayerRun
    {
        return $this->db->transaction(function () use ($playerId, $serial, $round, $move, $now): PlayerRun {
            $state = $this->states->lock($playerId, $now);
            $this->patrols->lockLatest($playerId);
            $current = $this->lock($playerId);
            $fight = $current?->fight;
            if ($current === null || $fight === null || !$current->isOpen() || $current->serial !== $serial || !$fight->isOpen() || $fight->round !== $round) {
                throw new RunRefused(RunRefusal::RunStale);
            }

            $fighter = $state->fighter();
            if (!$this->combat->allows($fight, $move, $fighter)) {
                throw new RunRefused(RunRefusal::MoveNotAllowed);
            }

            $result = $this->combat->play($fight, $move, $fighter, $now->getTimestamp());
            $fight = $result->fight;
            $state = $state->with(health: $result->player->health, supplies: $result->player->supplies);
            $run = $this->mustRun($current);
            $story = $this->stories->lock($playerId, $now);
            $next = $current->with($now, serial: $serial + 1, fight: $fight);

            if ($fight->status === FightStatus::Lost) {
                // The usual loss: carried supplies go, never gear, and the player is out until 0400.
                $lost = $state->supplies;
                $state = $state->with(health: 0, supplies: 0, outUntilReset: true);
                [$state, $board] = $this->boards->count($state, $this->tally($run, $fight), $now);
                $next = $next->with($now, status: RunStatus::Lost, changes: new Changes(0, -$lost), board: $board);
            } elseif ($fight->status === FightStatus::Won && $fight->boss !== null) {
                [$state, $next] = $this->win($state, $story, $run, $next, $now);
            } elseif ($fight->status === FightStatus::Won) {
                [$state, $board] = $this->boards->count($state, $this->tally($run, $fight), $now);
                $next = $next->with($now, board: $board);
            }

            $this->states->save($state, $now);
            $this->store($next);
            if (!$next->isOpen()) {
                $this->logEnd($next, $state, $run);
            }

            return $next;
        });
    }

    /**
     * Wear or pack the boss gear a win left waiting for room in the pack (decision 64). It can't be
     * left behind. Wearing it puts what was worn in the pack, so both need room.
     *
     * @param int $wornRow The row id of what the page showed worn in the gear's slot, 0 for nothing.
     *     Only wearing checks it.
     * @throws RunRefused
     */
    public function takeGear(int $playerId, int $serial, DropStatus $take, int $wornRow, \DateTimeImmutable $now): PlayerRun
    {
        if ($take !== DropStatus::Worn && $take !== DropStatus::Packed) {
            throw new \InvalidArgumentException('Boss gear is worn or packed.');
        }

        return $this->db->transaction(function () use ($playerId, $serial, $take, $wornRow, $now): PlayerRun {
            $state = $this->states->lock($playerId, $now);
            $this->patrols->lockLatest($playerId);
            $current = $this->lock($playerId);
            if ($current === null || $current->serial !== $serial || !$current->gearWaiting() || $current->gear === null) {
                throw new RunRefused(RunRefusal::RunStale);
            }
            $item = $this->states->armory()->find($current->gear->itemId) ?? throw new RunRefused(RunRefusal::RunStale);
            $inventory = $state->inventory;
            $inventories = $this->states->inventories();
            $off = null;
            if ($take === DropStatus::Worn) {
                $off = $inventory->worn($item->slot);
                if (($off->id ?? 0) !== $wornRow) {
                    throw new RunRefused(RunRefusal::RunStale);
                }
                if (!$item->wearableAt($state->level)) {
                    throw new RunRefused(RunRefusal::AboveLevel);
                }
                if ($off !== null && $inventory->packFull()) {
                    throw new RunRefused(RunRefusal::PackFull);
                }
                $row = $inventories->add($playerId, $item, false, $now);
                $inventories->wear($playerId, new OwnedItem($row, $item, false), $off);
            } else {
                if ($inventory->packFull()) {
                    throw new RunRefused(RunRefusal::PackFull);
                }
                $inventories->add($playerId, $item, false, $now);
            }

            $next = $current->with($now, serial: $serial + 1, gear: $current->gear->with($take));
            $this->store($next);
            $this->logger->info('Gear', [
                'player_id' => $playerId,
                'level' => $state->level,
                'action' => 'boss-' . $take->value,
                'item' => $item->id,
                'off' => $off?->item->id,
                'pack' => $inventory->packCount() + ($take === DropStatus::Packed || $off !== null ? 1 : 0),
            ]);

            return $next;
        });
    }

    /**
     * The player's run, locked until the transaction ends. Lock the player's day first
     * (PlayerStates::lock()), the order every action locks them in.
     */
    public function lock(int $playerId): ?PlayerRun
    {
        $row = $this->db->fetchOne('SELECT ' . self::COLUMNS . ' FROM player_runs WHERE player_id = ? FOR UPDATE', [$playerId]);

        return $row === null ? null : self::fromRow($row);
    }

    // The dev tools --------------------------------------------------------------------------

    /**
     * Start a run at any step: a card, a guard or the boss, from the player's health as it stands.
     * It uses no patrol and skips what the run waits on, but not a beaten boss, an open fight or
     * event, or no health. An open run is dropped first.
     *
     * @throws RunRefused
     * @throws \InvalidArgumentException For a run or a step that doesn't exist.
     */
    public function startAt(int $playerId, string $runId, int $step, \DateTimeImmutable $now): PlayerRun
    {
        $run = $this->run($runId) ?? throw new \InvalidArgumentException(sprintf('No run has the id "%s".', $runId));
        if ($step < 0 || $step >= $run->steps()) {
            throw new \InvalidArgumentException(sprintf('Run %s has steps 0 to %d.', $run->id, $run->steps() - 1));
        }

        return $this->db->transaction(function () use ($playerId, $run, $step, $now): PlayerRun {
            $state = $this->states->lock($playerId, $now);
            $latest = $this->patrols->lockLatest($playerId);
            $current = $this->lock($playerId);
            $story = $this->stories->lock($playerId, $now);
            $refusal = match (true) {
                $this->rules()->beaten($story, $run) => RunRefusal::Beaten,
                $latest?->status === PatrolStatus::Fight => RunRefusal::FightOpen,
                $latest?->status === PatrolStatus::Event => RunRefusal::EventOpen,
                $current !== null && $current->gearWaiting() => RunRefusal::GearWaiting,
                $state->outUntilReset => RunRefusal::OutUntilReset,
                $state->health <= 0 => RunRefusal::NoHealth,
                default => null,
            };
            if ($refusal !== null) {
                throw new RunRefused($refusal);
            }

            $serial = ($current->serial ?? 0) + 1;
            $fight = $run->fightAt($step);
            $next = PlayerRun::start($playerId, $run->id, $serial, $now)->with($now, step: $step);
            if ($fight !== null) {
                $next = $next->with($now, fight: $this->startFight($run, $fight, $state, false, $now));
            }
            // Health stays as it is: a run stops natural healing from here, so it is stored now.
            $this->states->save($state, $now);
            $this->store($next);

            return $next;
        });
    }

    /**
     * Make the boss's next turn its signature move: in the boss fight that is open, or in the run's
     * boss fight when it starts.
     *
     * @throws RunRefused
     */
    public function forceSignature(int $playerId, \DateTimeImmutable $now): PlayerRun
    {
        return $this->db->transaction(function () use ($playerId, $now): PlayerRun {
            $this->states->lock($playerId, $now);
            $current = $this->lock($playerId);
            if ($current === null || !$current->isOpen()) {
                throw new RunRefused(RunRefusal::RunStale);
            }
            $fight = $current->fight;
            $boss = $fight?->boss;
            if ($fight !== null && $fight->isOpen() && $boss !== null) {
                if ($boss->guardCalled) {
                    // The extra guard comes once a fight.
                    throw new RunRefused(RunRefusal::MoveNotAllowed);
                }
                $next = $current->with($now, fight: $fight->withBoss($boss->with(force: true)));
            } else {
                $next = $current->with($now, nextSignature: true);
            }
            $this->store($next);

            return $next;
        });
    }

    /**
     * Set a boss beaten or not, with what a win sets and nothing it pays: the flag, which opens the
     * last set or frees Columbus. City Hall beaten needs Bakalar beaten, so setting it sets both, and
     * clearing Bakalar clears both. An open run is dropped.
     */
    public function setBeaten(int $playerId, string $runId, bool $beaten, \DateTimeImmutable $now): PlayerStory
    {
        $run = $this->run($runId) ?? throw new \InvalidArgumentException(sprintf('No run has the id "%s".', $runId));
        $first = $this->rules()->isFirstRun($run);

        return $this->devChange($playerId, $now, static fn (PlayerStory $story): PlayerStory => match (true) {
            $first && $beaten => $story->with(bakalarBeaten: true),
            $first => $story->with(bakalarBeaten: false, cityHallBeaten: false),
            $beaten => $story->with(bakalarBeaten: true, cityHallBeaten: true),
            default => $story->with(cityHallBeaten: false),
        });
    }

    /**
     * Free Columbus: the whole story to its end, invasion night done, every briefing had, every set
     * found and both bosses beaten, with nothing paid. Or take it back: City Hall not beaten again.
     */
    public function free(int $playerId, bool $free, \DateTimeImmutable $now): PlayerStory
    {
        if ($free) {
            $rules = $this->rules();
            $this->stories->setStep($playerId, $rules->briefingCount(), count($rules->book()->sets), $now);
        }

        return $this->devChange($playerId, $now, static fn (PlayerStory $story): PlayerStory => $free
            ? $story->with(bakalarBeaten: true, cityHallBeaten: true)
            : $story->with(cityHallBeaten: false));
    }

    /**
     * Forget the bosses: neither beaten, and no run, open or played.
     */
    public function reset(int $playerId, \DateTimeImmutable $now): PlayerStory
    {
        return $this->devChange($playerId, $now, static fn (PlayerStory $story): PlayerStory => $story->with(bakalarBeaten: false, cityHallBeaten: false), true);
    }

    /**
     * Lock the player's day, run and story, drop an open run, or every run with $forget, and change
     * the story, in one transaction.
     *
     * @param \Closure(PlayerStory): PlayerStory $change
     */
    private function devChange(int $playerId, \DateTimeImmutable $now, \Closure $change, bool $forget = false): PlayerStory
    {
        $this->db->transaction(function () use ($playerId, $now, $change, $forget): void {
            $this->states->lock($playerId, $now);
            $this->patrols->lockLatest($playerId);
            $current = $this->lock($playerId);
            if ($current !== null && ($forget || $current->isOpen())) {
                $this->db->execute('DELETE FROM player_runs WHERE player_id = ?', [$playerId]);
            }
            $story = $this->stories->lock($playerId, $now);
            $this->stories->save($change($story), $now);
        });

        return $this->stories->current($playerId);
    }

    /**
     * A fight of the run, at its start: a guard grown to the player's level, as on patrol, at the
     * run's guard share of its health and Attack (decision 66), or the boss with its own numbers and
     * its signature move. Fall back is off in both, and Fight it out in the boss's.
     */
    private function startFight(BossRun $run, int $fight, PlayerState $state, bool $force, \DateTimeImmutable $now): Fight
    {
        if ($run->isBoss($fight)) {
            return $this->combat->startBoss($run->boss, $this->bosses->boss($run), $this->bosses->signature($run), $state->fighter(), $now->getTimestamp(), $force);
        }

        return $this->combat->startGuard($this->catalog->enemy($run->enemyOf($fight)), $state->fighter(), $now->getTimestamp(), $this->bosses->guardPercent($run));
    }

    /**
     * What a fight of the run counts on the board: a guard as its enemy, and the boss as an enemy of
     * no role and no side, which counts only toward jobs that ask for neither.
     */
    private function tally(BossRun $run, Fight $fight): Tally
    {
        return Tally::fight($fight, $fight->enemyId === $run->boss ? null : $this->catalog->enemy($fight->enemyId));
    }

    /**
     * The win, once, when the boss goes down: its XP and supplies, with the hunter's share, the
     * level-up, the boss gear, the boss's flag, the board's count and a second wind.
     *
     * @return array{PlayerState, PlayerRun}
     */
    private function win(PlayerState $state, PlayerStory $story, BossRun $run, PlayerRun $next, \DateTimeImmutable $now): array
    {
        $rules = $this->states->rules();
        $boss = $this->bosses->boss($run);
        $reward = $this->patrols->rules()->reward($boss, Risk::Patrol, $rules->bonuses()->suppliesPercent($state->background()));
        $xp = min(PlayerStates::MAX_XP, $state->xp + $reward->xp);
        $state = $state->with(
            xp: $xp,
            supplies: min(PlayerStates::MAX_SUPPLIES, $state->supplies + $reward->supplies),
            fightsWon: min(PlayerStates::MAX_FIGHTS_WON, $state->fightsWon + 1),
        );

        $levelUp = null;
        $level = $rules->levels()->level($xp);
        if ($level > $state->level) {
            $stats = $this->states->stats($state->playerId, $level, $state->stats->loadout);
            $levelUp = new LevelUp($state->level, $level);
            $state = $state->with(health: min($stats->maxHealth, $state->health + $stats->maxHealth - $state->maxHealth), stats: $stats);
        }

        $gear = null;
        $item = $this->states->armory()->find($run->gear);
        if ($item !== null) {
            if ($state->inventory->packFull()) {
                $gear = new Drop($item->id, DropStatus::Waiting);
            } else {
                $this->states->inventories()->add($state->playerId, $item, false, $now);
                $gear = new Drop($item->id, DropStatus::Packed);
            }
        }

        $this->stories->save($this->rules()->isFirstRun($run) ? $story->with(bakalarBeaten: true) : $story->with(cityHallBeaten: true), $now);
        [$state, $board] = $this->boards->count($state, $this->tally($run, $next->fight ?? throw new \LogicException('A win needs its fight.')), $now);
        $wind = $this->boards->windFromBoss($state->playerId, $state->gameDay, $now);

        // The net locks last, after the board: the level-up's post, then the win's.
        if ($levelUp !== null) {
            $this->eventPosts?->levelUp($state->playerId, $levelUp, $now);
        }
        $this->eventPosts?->runWon($state->playerId, $run->id, $now);

        return [$state, $next->with(
            $now,
            status: RunStatus::Won,
            changes: new Changes($reward->xp, $reward->supplies),
            levelUp: $levelUp,
            gear: $gear,
            wind: $wind,
            board: $board,
        )];
    }

    private function mustRun(PlayerRun $current): BossRun
    {
        return $this->run($current->runId) ?? throw new \UnexpectedValueException(sprintf('config/story.php has no run "%s".', $current->runId));
    }

    private function store(PlayerRun $run): void
    {
        $board = !$run->board->isNothing();
        $this->db->execute(
            'INSERT INTO player_runs (' . self::COLUMNS . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            . ' ON DUPLICATE KEY UPDATE run_id = VALUES(run_id), serial = VALUES(serial), status = VALUES(status), step = VALUES(step),'
            . ' fight = VALUES(fight), next_signature = VALUES(next_signature), xp = VALUES(xp), supplies = VALUES(supplies),'
            . ' level_from = VALUES(level_from), level_to = VALUES(level_to), gear_item = VALUES(gear_item), gear_status = VALUES(gear_status),'
            . ' wind = VALUES(wind), board_jobs = VALUES(board_jobs), board_pay = VALUES(board_pay), board_wind = VALUES(board_wind),'
            . ' started_at = VALUES(started_at), updated_at = VALUES(updated_at)',
            [
                $run->playerId,
                $run->runId,
                $run->serial,
                $run->status->value,
                $run->step,
                $run->fight?->toJson(),
                $run->nextSignature ? 1 : 0,
                $run->changes->xp,
                $run->changes->supplies,
                $run->levelUp?->from,
                $run->levelUp?->to,
                $run->gear?->itemId,
                $run->gear?->status->value,
                $run->wind?->value,
                $board ? implode(',', $run->board->finished) : null,
                $board ? $run->board->pay : null,
                $board ? $run->board->wind?->value : null,
                Time::db($run->startedAt),
                Time::db($run->updatedAt),
            ],
        );
    }

    /**
     * One line in the log for every run that ends, for balance checks. No names, no emails.
     */
    private function logEnd(PlayerRun $run, PlayerState $state, BossRun $boss): void
    {
        $fight = $boss->fightAt($run->step);
        $this->logger->info('Run finished', [
            'player_id' => $run->playerId,
            'level' => $state->level,
            'run' => $run->runId,
            'serial' => $run->serial,
            'result' => $run->status->value,
            'fight' => $fight === null ? null : $boss->enemyOf($fight),
            'rounds' => $run->fight?->round,
            'xp' => $run->changes->xp,
            'supplies' => $run->changes->supplies,
            'health_left' => $state->health,
            'level_up' => $run->levelUp?->to,
            'gear' => $run->gear?->status->value,
            'second_wind' => $run->wind?->value,
            'board_jobs' => $run->board->finished === [] ? null : implode(',', $run->board->finished),
            'board_pay' => $run->board->pay,
        ]);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function fromRow(array $row): PlayerRun
    {
        $status = RunStatus::tryFrom(Row::string($row, 'status'));
        if ($status === null) {
            throw new \UnexpectedValueException('A stored run has an unknown status.');
        }
        $fight = Row::nullableString($row, 'fight');
        $levelFrom = Row::nullableInt($row, 'level_from');
        $levelTo = Row::nullableInt($row, 'level_to');
        $gearItem = Row::nullableString($row, 'gear_item');
        $gearStatus = DropStatus::tryFrom(Row::nullableString($row, 'gear_status') ?? '');
        $boardJobs = Row::nullableString($row, 'board_jobs');

        return new PlayerRun(
            Row::int($row, 'player_id'),
            Row::string($row, 'run_id'),
            Row::int($row, 'serial'),
            $status,
            Row::int($row, 'step'),
            $fight === null ? null : Fight::fromJson($fight),
            Row::int($row, 'next_signature') === 1,
            new Changes(Row::int($row, 'xp'), Row::int($row, 'supplies')),
            $levelFrom !== null && $levelTo !== null && $levelTo > $levelFrom ? new LevelUp($levelFrom, $levelTo) : null,
            $gearItem !== null && $gearStatus !== null ? new Drop($gearItem, $gearStatus) : null,
            WindNews::tryFrom(Row::nullableString($row, 'wind') ?? ''),
            $boardJobs === null ? BoardNews::none() : new BoardNews(
                $boardJobs === '' ? [] : explode(',', $boardJobs),
                Row::nullableInt($row, 'board_pay') ?? 0,
                WindNews::tryFrom(Row::nullableString($row, 'board_wind') ?? ''),
            ),
            Row::time($row, 'started_at'),
            Row::time($row, 'updated_at'),
        );
    }
}
