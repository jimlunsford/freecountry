<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Account\Player;
use FreeCountry\Clock\GameClock;
use FreeCountry\Game\Board\BoardNews;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\Board\WindNews;
use FreeCountry\Game\Gear\PlayerGear;
use FreeCountry\Game\Patrol\PatrolStatus;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Story\BossRun;
use FreeCountry\Game\Story\BossRuns;
use FreeCountry\Game\Story\PlayerStory;
use FreeCountry\Game\Story\RunRefused;
use FreeCountry\Game\Story\RunStatus;
use FreeCountry\Game\Story\Stories;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\Support\Logger;
use FreeCountry\View\BoardText;
use FreeCountry\View\GearText;
use FreeCountry\View\RunText;
use FreeCountry\View\View;

/**
 * Dev tools for testing the game day on the dev site: jump to the next 0400, set health,
 * patrols left, level, XP and the stash, give supplies, let time pass for natural healing, and set
 * or clear the out-until-0400 lock. For gear: give yourself any item by id, make your next win drop
 * gear, and empty your pack. For the story: replay invasion night, set the story step, make the
 * next patrol a story event, and reset the story. For the boss runs: start one at any step, make
 * the boss's next turn its signature move, set a boss beaten or not, free Columbus or take it back,
 * and reset the bosses. For the safehouse board: set today's board or go back to the day's own, finish a job, set the full-board
 * day count, give a second wind as from the board or from a boss, and clear "used today". The page
 * also shows Attack, Defense, what you wear, the patrol in progress, if there is one, and where the
 * story and the board stand.
 *
 * Development only and admins only. config/routes.php adds these addresses only when app.env
 * is "development", so in production they don't exist. Anyone who isn't a logged-in admin gets
 * the same 404 as an address that doesn't exist. Every use is logged.
 */
final class DevToolsController
{
    /** Tools that take a number. */
    private const NUMBER_TOOLS = ['health', 'supplies', 'stashed', 'time', 'patrols', 'level', 'xp'];

    /** Tools without a number. */
    private const PLAIN_TOOLS = ['jump', 'clock', 'lock', 'unlock', 'drop-on', 'drop-off', 'empty-pack'];

    /** The tool that takes an item id. */
    private const GIVE = 'give';

    /** The story tools without a number. */
    private const STORY_TOOLS = ['night-replay', 'story-next-on', 'story-next-off', 'story-reset'];

    /**
     * The boss run tools. run-start takes a run and a step, as "<run id>:<step>", boss-on and
     * boss-off a run id. The rest take nothing.
     */
    private const RUN_TOOLS = ['run-start', 'run-signature', 'boss-on', 'boss-off', 'free-on', 'free-off', 'boss-reset'];

    /** The tool that sets the story step. It takes two numbers: briefings had and sets found. */
    private const STORY_STEP = 'story-step';

    /**
     * The board's tools. board-set takes a job for each place on the board, job-finish a job and
     * full-boards a number. The rest take nothing.
     */
    private const BOARD_TOOLS = ['board-set', 'board-clear', 'job-finish', 'full-boards', 'wind-board', 'wind-boss', 'wind-clear'];

    /**
     * @param \Closure(): Response $notFound The app's 404 page.
     */
    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly PlayerGear $gear,
        private readonly Stories $stories,
        private readonly Boards $boards,
        private readonly BossRuns $runs,
        private readonly GearText $gearText,
        private readonly BoardText $boardText,
        private readonly Flash $flash,
        private readonly Logger $logger,
        private readonly \Closure $notFound,
    ) {
    }

    public function show(Request $request): Response
    {
        $now = $this->clock->now();
        $admin = $this->admin($request, $now);
        if ($admin === null) {
            return ($this->notFound)();
        }

        $state = $this->states->current($admin->id, $now);
        $clockDay = $this->clock->day($now);

        return Response::html($this->view->page('dev/tools', [
            'pageTitle' => 'Dev tools',
            'activeTab' => 'town',
            'state' => $state,
            'patrol' => $this->patrols->latest($admin->id),
            'clockDay' => $clockDay,
            'daysAhead' => GameClock::daysBetween($clockDay, $state->gameDay),
            'maxLevel' => $this->states->maxLevel(),
            'minutesToFull' => $this->states->healing()->naturalMinutesToFull,
            'fightOpen' => $this->patrols->latest($admin->id)?->status === PatrolStatus::Fight,
            'resetTime' => $this->clock->dailyReset(),
            'items' => $this->itemChoices(),
            'story' => $this->storyNow($this->stories->current($admin->id), $state),
            'runs' => $this->runsNow($this->stories->current($admin->id), $state),
            'board' => $this->boardNow($admin->id, $state),
            'jobs' => $this->jobChoices($state->gameDay),
            'boardNews' => SafehouseController::news($this->flash, $this->boardText, $state->gameDay),
            'flash' => $this->flash->take(),
        ]));
    }

    public function use(Request $request): Response
    {
        $now = $this->clock->now();
        $admin = $this->admin($request, $now);
        if ($admin === null) {
            return ($this->notFound)();
        }

        $tool = $request->postString('tool') ?? '';
        $raw = trim($request->postString('value') ?? '');
        $value = preg_match('/\A-?\d{1,9}\z/', $raw) === 1 ? (int) $raw : null;

        if ($tool === self::GIVE) {
            return $this->give($admin, $raw, $now);
        }
        if ($tool === self::STORY_STEP) {
            return $this->storyStep($admin, $request, $now);
        }
        if (in_array($tool, self::STORY_TOOLS, true)) {
            return $this->storyTool($admin, $tool, $now);
        }
        if (in_array($tool, self::RUN_TOOLS, true)) {
            return $this->runTool($admin, $tool, $raw, $now);
        }
        if (in_array($tool, self::BOARD_TOOLS, true)) {
            return $this->boardTool($admin, $tool, $request, $now);
        }
        if (!in_array($tool, [...self::NUMBER_TOOLS, ...self::PLAIN_TOOLS], true)) {
            return $this->done($admin, $tool, null, Flash::ALERT, 'Unknown tool.');
        }
        if ($tool === 'empty-pack') {
            $left = $this->gear->emptyPack($admin->id, $now);

            return $this->done($admin, $tool, null, Flash::DONE, sprintf('Left %d %s behind. Your pack is empty. What you wear stays.', $left, $left === 1 ? 'item' : 'items'));
        }
        if (in_array($tool, self::NUMBER_TOOLS, true) && $value === null) {
            return $this->done($admin, $tool, $raw, Flash::ALERT, 'Enter a whole number.');
        }

        try {
            $state = match ($tool) {
                'jump' => $this->states->jumpToNextDay($admin->id, $now),
                'clock' => $this->states->backToTheClock($admin->id, $now),
                'health' => $this->states->setHealth($admin->id, $value, $now),
                'supplies' => $this->states->addSupplies($admin->id, $value, $now),
                'stashed' => $this->states->setStashed($admin->id, $value, $now),
                'time' => $this->states->letTimePass($admin->id, $value, $now),
                'patrols' => $this->states->setPatrolsLeft($admin->id, $value, $now),
                'level' => $this->states->setLevel($admin->id, $value, $now),
                'xp' => $this->states->setXp($admin->id, $value, $now),
                'lock' => $this->states->setOutUntilReset($admin->id, true, $now),
                'drop-on' => $this->states->setDropNextWin($admin->id, true, $now),
                'drop-off' => $this->states->setDropNextWin($admin->id, false, $now),
                default => $this->states->setOutUntilReset($admin->id, false, $now),
            };
        } catch (\InvalidArgumentException $exception) {
            return $this->done($admin, $tool, $raw, Flash::ALERT, $exception->getMessage());
        }

        $message = match ($tool) {
            'jump' => $this->patrols->latest($admin->id)?->status === PatrolStatus::Fight
                ? sprintf('Jumped to %s. Game day %s started: patrols refilled, lock lifted. Your fight is still open, so your health stays.', $this->clock->dailyReset(), $state->gameDay)
                : sprintf('Jumped to %s. Game day %s started: patrols refilled, health full, lock lifted.', $this->clock->dailyReset(), $state->gameDay),
            'clock' => sprintf('Back on the clock\'s day, %s. Nothing else changed.', $state->gameDay),
            'health' => sprintf('Health set to %d.', $state->health),
            'supplies' => sprintf('Added %d supplies. You carry %d.', $value, $state->supplies),
            'stashed' => sprintf('Stash set to %d.', $state->stashed),
            'time' => $this->timePassed($admin, $value, $state),
            'patrols' => sprintf('Patrols left set to %d.', $state->patrolsLeft),
            'level' => sprintf('Level set to %d, with XP at its mark, %d. Health is %d/%d, Attack %d, Defense %d.', $state->level, $state->xp, $state->health, $state->maxHealth, $state->stats->attack, $state->stats->defense),
            'xp' => sprintf('XP set to %d. That is level %d. Health is %d/%d, Attack %d, Defense %d.', $state->xp, $state->level, $state->health, $state->maxHealth, $state->stats->attack, $state->stats->defense),
            'lock' => sprintf('Out until %s.', $this->clock->dailyReset()),
            'drop-on' => 'Your next win drops gear: from the beaten enemy\'s side, at your level\'s tier, a weapon or armor at even odds.',
            'drop-off' => 'Your next win drops gear only by chance.',
            default => 'The lock is cleared.',
        };

        return $this->done($admin, $tool, $raw === '' ? null : $raw, Flash::DONE, $message);
    }

    /**
     * What letting time pass did. Health doesn't come back while it is full, a fight is open or
     * the player is out until 0400, so the message says when nothing changed and why.
     */
    private function timePassed(Player $admin, ?int $minutes, PlayerState $state): string
    {
        $passed = sprintf('Moved your healing clock back %d minutes.', $minutes ?? 0);

        return match (true) {
            $state->outUntilReset => $passed . ' You are out until ' . $this->clock->dailyReset() . ', so no health comes back.',
            $this->patrols->latest($admin->id)?->status === PatrolStatus::Fight => $passed . ' A fight is open, so no health comes back.',
            $state->health >= $state->maxHealth => $passed . ' Your health is full.',
            default => $passed . sprintf(' Health is now %d.', $state->health),
        };
    }

    /**
     * Where the admin's story stands, for the page.
     *
     * @return array{nightDone: bool, nightStep: int, briefingsHad: int, briefings: int, setsFound: int, sets: int, eventsFound: int, events: int, openSet: int|null, due: int|null, share: int, waiting: bool, next: bool}
     */
    private function storyNow(PlayerStory $story, PlayerState $state): array
    {
        $rules = $this->stories->rules();

        return [
            'nightDone' => $story->nightDone,
            'nightStep' => $story->nightStep,
            'briefingsHad' => $story->briefingsHad,
            'briefings' => $rules->briefingCount(),
            'setsFound' => $rules->setsFound($story),
            'sets' => count($rules->book()->sets),
            'eventsFound' => count($story->found),
            'events' => count($rules->book()->events),
            'openSet' => $rules->openSet($story),
            'due' => $rules->dueBriefing($story, $state->level),
            'share' => $rules->share($story),
            'waiting' => $rules->waiting($story, $state->level),
            'next' => $story->next,
        ];
    }

    /**
     * Where the admin's boss runs stand, for the page: the run they are on or played last, each
     * boss beaten or not, whether Columbus is free, what the town's boss button shows, and every
     * step of every run for the start tool.
     *
     * @return array{current: string, bosses: list<array{id: string, name: string, beaten: bool}>, freed: bool, town: string, steps: list<array{value: string, label: string}>, open: bool}
     */
    private function runsNow(PlayerStory $story, PlayerState $state): array
    {
        $rules = $this->runs->rules();
        $current = $this->runs->current($state->playerId);
        $on = $current === null ? null : $this->runs->run($current->runId);

        $bosses = [];
        $steps = [];
        foreach ($rules->book()->runs as $run) {
            $bosses[] = ['id' => $run->id, 'name' => RunText::name($run), 'beaten' => $rules->beaten($story, $run)];
            for ($step = 0; $step < $run->steps(); $step++) {
                $steps[] = ['value' => $run->id . ':' . $step, 'label' => sprintf('%s, step %d: %s', RunText::name($run), $step + 1, self::stepName($run, $step))];
            }
        }

        $town = $rules->townRun($story);
        $waits = $town === null ? [] : $rules->runWaits($story, $state->level, $town);

        return [
            'current' => match (true) {
                $current === null || $on === null => 'None yet',
                $current->isOpen() => sprintf(
                    '%s, open at step %d of %d: %s%s',
                    RunText::name($on),
                    $current->step + 1,
                    $on->steps(),
                    self::stepName($on, $current->step),
                    $current->fight === null ? '' : sprintf(', round %d', $current->fight->round + 1),
                ),
                default => sprintf(
                    '%s, %s%s',
                    RunText::name($on),
                    $current->status === RunStatus::Won ? 'won' : 'lost',
                    $current->gearWaiting() ? ', boss gear waiting' : '',
                ),
            },
            'bosses' => $bosses,
            'freed' => $rules->freed($story),
            'town' => match (true) {
                $town === null => 'No boss button',
                $waits === [] => sprintf('%s, open', RunText::name($town)),
                default => sprintf('%s, waits: %s', RunText::name($town), implode(', ', array_map(static fn ($wait): string => $wait->value, $waits))),
            },
            'steps' => $steps,
            'open' => $current !== null && $current->isOpen(),
        ];
    }

    /**
     * A run's step in a few words: "card 2", "fight 1, guard <enemy id>" or "the boss".
     */
    private static function stepName(BossRun $run, int $step): string
    {
        $fight = $run->fightAt($step);

        return match (true) {
            $fight === null => sprintf('card %d', $run->cardAt($step) ?? 0),
            $run->isBoss($fight) => sprintf('the boss, %s', $run->boss),
            default => sprintf('fight %d, guard %s', $fight + 1, $run->enemyOf($fight)),
        };
    }

    /**
     * The boss run tools.
     */
    private function runTool(Player $admin, string $tool, string $raw, \DateTimeImmutable $now): Response
    {
        try {
            $message = match ($tool) {
                'run-start' => $this->startRun($admin, $raw, $now),
                'run-signature' => $this->forceSignature($admin, $now),
                'boss-on', 'boss-off' => $this->setBeaten($admin, $raw, $tool === 'boss-on', $now),
                'free-on' => $this->freeColumbus($admin, true, $now),
                'free-off' => $this->freeColumbus($admin, false, $now),
                default => $this->resetBosses($admin, $now),
            };
        } catch (RunRefused $refused) {
            return $this->done($admin, $tool, $raw === '' ? null : $raw, Flash::ALERT, $refused->refusal->message(ClockData::reset($this->clock, $now)));
        } catch (\InvalidArgumentException $exception) {
            return $this->done($admin, $tool, $raw === '' ? null : $raw, Flash::ALERT, $exception->getMessage());
        }

        return $this->done($admin, $tool, $raw === '' ? null : $raw, Flash::DONE, $message);
    }

    /**
     * Start a run at the step the form names, as "<run id>:<step>".
     *
     * @throws RunRefused
     */
    private function startRun(Player $admin, string $raw, \DateTimeImmutable $now): string
    {
        [$runId, $stepRaw] = array_pad(explode(':', $raw, 2), 2, '');
        $step = Form::number($stepRaw);
        $run = $this->runs->run($runId);
        if ($run === null || $step === null) {
            throw new \InvalidArgumentException('Pick a run and a step.');
        }
        $started = $this->runs->startAt($admin->id, $run->id, $step, $now);

        return sprintf(
            '%s started at step %d of %d: %s. No patrol was used, and your health is as it was. Go to the run from the town, or at /run.',
            RunText::name($run),
            $started->step + 1,
            $run->steps(),
            self::stepName($run, $started->step),
        );
    }

    /**
     * @throws RunRefused
     */
    private function forceSignature(Player $admin, \DateTimeImmutable $now): string
    {
        $run = $this->runs->forceSignature($admin->id, $now);

        return $run->fight?->boss !== null && $run->fight->isOpen()
            ? 'The boss\'s next turn is its signature move.'
            : 'The run\'s boss fight opens with the boss\'s signature move.';
    }

    private function setBeaten(Player $admin, string $runId, bool $beaten, \DateTimeImmutable $now): string
    {
        $run = $this->runs->run($runId) ?? throw new \InvalidArgumentException('Pick a run.');
        $this->runs->setBeaten($admin->id, $run->id, $beaten, $now);
        $first = $this->runs->rules()->isFirstRun($run);

        return match (true) {
            $beaten && $first => sprintf('%s is beaten, with nothing paid. The last set opens once every briefing is had. An open run was dropped.', RunText::name($run)),
            $beaten => sprintf('%s is beaten, with nothing paid, and the bosses before it too. Columbus is free. An open run was dropped.', RunText::name($run)),
            $first => sprintf('%s is not beaten, and no boss after it is either. An open run was dropped.', RunText::name($run)),
            default => sprintf('%s is not beaten. Columbus is occupied again. An open run was dropped.', RunText::name($run)),
        };
    }

    private function freeColumbus(Player $admin, bool $free, \DateTimeImmutable $now): string
    {
        $this->runs->free($admin->id, $free, $now);

        return $free
            ? 'Columbus is free: invasion night done, every briefing had, every set found and both bosses beaten, with nothing paid. An open run was dropped.'
            : 'Columbus is taken back: City Hall is not beaten. Bakalar stays beaten. An open run was dropped.';
    }

    private function resetBosses(Player $admin, \DateTimeImmutable $now): string
    {
        $this->runs->reset($admin->id, $now);

        return 'The bosses are reset: neither is beaten, and no run is open or played.';
    }

    /**
     * Set the story step: invasion night done, the briefings had and the sets found, from the form's
     * two numbers. No supply drop is paid.
     */
    private function storyStep(Player $admin, Request $request, \DateTimeImmutable $now): Response
    {
        $briefingsRaw = trim($request->postString('briefings') ?? '');
        $setsRaw = trim($request->postString('sets') ?? '');
        $raw = sprintf('briefings %s, sets %s', $briefingsRaw, $setsRaw);
        $briefings = Form::number($briefingsRaw);
        $sets = Form::number($setsRaw);
        if ($briefings === null || $sets === null) {
            return $this->done($admin, self::STORY_STEP, $raw, Flash::ALERT, 'Enter whole numbers.');
        }

        try {
            $story = $this->stories->setStep($admin->id, $briefings, $sets, $now);
        } catch (\InvalidArgumentException $exception) {
            return $this->done($admin, self::STORY_STEP, $raw, Flash::ALERT, $exception->getMessage());
        }

        $rules = $this->stories->rules();
        $due = $rules->dueBriefing($story, $this->states->current($admin->id, $now)->level);

        return $this->done($admin, self::STORY_STEP, $raw, Flash::DONE, sprintf(
            'Invasion night is done, with %d of %d briefings had and %d of %d sets found. No drop was paid. %s',
            $story->briefingsHad,
            $rules->briefingCount(),
            $rules->setsFound($story),
            count($rules->book()->sets),
            $due === null ? 'No briefing is due.' : sprintf('Briefing %d is due: Harlan wants to see you in town.', $due),
        ));
    }

    /**
     * The story tools without a number.
     */
    private function storyTool(Player $admin, string $tool, \DateTimeImmutable $now): Response
    {
        $story = match ($tool) {
            'night-replay' => $this->stories->replayNight($admin->id, $now),
            'story-next-on' => $this->stories->setNext($admin->id, true, $now),
            'story-next-off' => $this->stories->setNext($admin->id, false, $now),
            default => $this->resetStory($admin, $now),
        };
        $open = $this->stories->rules()->openSet($story);

        $message = match ($tool) {
            'night-replay' => 'Invasion night starts again from its first card. Your briefings and story events stay. The town sends you to it.',
            'story-next-on' => $open === null
                ? 'On. No set is open now, so it waits: the first patrol once a set opens runs into a story event.'
                : sprintf('On. Your next patrol runs into a story event from set %d.', $open),
            'story-next-off' => 'Off. Story events turn up at the share, or on every patrol while a step waits for its set.',
            default => 'Your story is reset: invasion night comes first, with no briefings had, no story events found and no boss beaten or run.',
        };

        return $this->done($admin, $tool, null, Flash::DONE, $message);
    }

    /**
     * Reset the story, and the bosses with it: no boss beaten, and no run.
     */
    private function resetStory(Player $admin, \DateTimeImmutable $now): PlayerStory
    {
        $this->runs->reset($admin->id, $now);

        return $this->stories->reset($admin->id);
    }

    /**
     * Where the admin's board stands, for the page: today's jobs with their progress, whether the
     * dev tools set the board, the full-board days and the second winds.
     *
     * @return array{jobs: list<array{id: string, progress: int, count: int, pay: int, done: bool}>, devBoard: bool, fullBoards: int, every: int, held: int, most: int, usedToday: bool}
     */
    private function boardNow(int $playerId, PlayerState $state): array
    {
        $board = $this->boards->current($playerId, $state->gameDay);
        $rules = $this->boards->rules();
        $jobs = [];
        foreach ($board->jobs as $job) {
            $jobs[] = [
                'id' => $job,
                'progress' => $board->isDone($job) ? $rules->count($job) : $board->progress($job),
                'count' => $rules->count($job),
                'pay' => $rules->pay($job),
                'done' => $board->isDone($job),
            ];
        }

        return [
            'jobs' => $jobs,
            'devBoard' => $board->devBoard,
            'fullBoards' => $board->fullBoards,
            'every' => $rules->windEvery,
            'held' => $board->secondWinds,
            'most' => $rules->windsHeld,
            'usedToday' => $board->usedWindToday(),
        ];
    }

    /**
     * Every job, for the board tools: its id and its line for the game day.
     *
     * @return list<array{id: string, label: string}>
     */
    private function jobChoices(string $gameDay): array
    {
        $choices = [];
        foreach (array_keys($this->boards->rules()->jobs()) as $job) {
            $choices[] = ['id' => $job, 'label' => sprintf('%s: %s', $job, $this->boardText->job($job, $gameDay))];
        }

        return $choices;
    }

    /**
     * The board's tools. Finishing a job pays it, and a full board counts and can give a second
     * wind, as in play: the next page shows it on the board's panel.
     */
    private function boardTool(Player $admin, string $tool, Request $request, \DateTimeImmutable $now): Response
    {
        $size = $this->boards->rules()->boardSize;
        $raw = trim($request->postString('value') ?? '');
        if ($tool === 'board-set') {
            $picked = [];
            for ($place = 1; $place <= $size; $place++) {
                $picked[] = trim($request->postString('job' . $place) ?? '');
            }
            $raw = implode(',', $picked);
        }

        try {
            $message = match ($tool) {
                'board-set' => sprintf(
                    'Today\'s board is set: %s. Progress on it starts at 0. At %s the day\'s own board comes back.',
                    implode(', ', $this->boards->setBoard($admin->id, explode(',', $raw), $now)->jobs),
                    $this->clock->dailyReset(),
                ),
                'board-clear' => sprintf('Back to the day\'s own board: %s. Progress on it starts at 0.', implode(', ', $this->boards->clearBoard($admin->id, $now)->jobs)),
                'job-finish' => $this->finishJob($admin, $raw, $now),
                'full-boards' => $this->setFullBoards($admin, $raw, $now),
                'wind-board', 'wind-boss' => $this->giveWind($admin, $tool === 'wind-boss' ? WindNews::FromBoss : WindNews::FromBoard, $now),
                default => $this->clearWindUsed($admin, $now),
            };
        } catch (\InvalidArgumentException $exception) {
            return $this->done($admin, $tool, $raw === '' ? null : $raw, Flash::ALERT, $exception->getMessage());
        }

        return $this->done($admin, $tool, $raw === '' ? null : $raw, Flash::DONE, $message);
    }

    /**
     * Finish a job on today's board, as if it had counted to the end: it pays, and a full board
     * counts and can give a second wind.
     */
    private function finishJob(Player $admin, string $job, \DateTimeImmutable $now): string
    {
        $news = $this->boards->finishJob($admin->id, $job, $now);
        $board = $this->boards->current($admin->id, $this->states->current($admin->id, $now)->gameDay);
        $this->flash->setResult(SafehouseController::BOARD, $news->toValues());

        return sprintf(
            'Finished %s. It paid %d supplies into what you carry. %d of %d done today.%s',
            $job,
            $news->pay,
            $board->doneCount(),
            count($board->jobs),
            $board->isFull() ? sprintf(' A full board: %d full-board days so far.', $board->fullBoards) : '',
        );
    }

    private function setFullBoards(Player $admin, string $raw, \DateTimeImmutable $now): string
    {
        $count = Form::number($raw) ?? throw new \InvalidArgumentException('Enter a whole number.');
        $board = $this->boards->setFullBoards($admin->id, $count, $now);
        $every = $this->boards->rules()->windEvery;

        return sprintf(
            'Full-board days set to %d. The next full board is day %d, and day %d gives a second wind.',
            $board->fullBoards,
            $board->fullBoards + 1,
            (intdiv($board->fullBoards, $every) + 1) * $every,
        );
    }

    private function giveWind(Player $admin, WindNews $from, \DateTimeImmutable $now): string
    {
        $wind = $this->boards->giveWindAs($admin->id, $from, $now);
        $this->flash->setResult(SafehouseController::BOARD, (new BoardNews([], 0, $wind))->toValues());
        $held = $this->boards->current($admin->id, $this->states->current($admin->id, $now)->gameDay)->secondWinds;

        return $wind === WindNews::HoldingTwo
            ? sprintf('You hold %d already, the most, so nothing came.', $held)
            : sprintf('A second wind, as from %s. You hold %d.', $from === WindNews::FromBoss ? 'a boss' : 'the board', $held);
    }

    private function clearWindUsed(Player $admin, \DateTimeImmutable $now): string
    {
        $held = $this->boards->clearWindUsed($admin->id, $now)->secondWinds;

        return sprintf('Used today is cleared. You hold %d second %s.', $held, $held === 1 ? 'wind' : 'winds');
    }

    /**
     * Put an item in the admin's pack, by id, at any level.
     */
    private function give(Player $admin, string $itemId, \DateTimeImmutable $now): Response
    {
        try {
            $inventory = $this->gear->give($admin->id, $itemId, $now);
        } catch (\InvalidArgumentException $exception) {
            return $this->done($admin, self::GIVE, $itemId, Flash::ALERT, $exception->getMessage());
        }
        $item = $this->gear->armory()->find($itemId);

        return $this->done($admin, self::GIVE, $itemId, Flash::DONE, sprintf(
            'Put %s in your pack. It holds %d of %d.',
            $item === null ? $itemId : $this->gearText->name($item),
            $inventory->packCount(),
            $inventory->packSize,
        ));
    }

    /**
     * Every item, for the give tool: grouped by content file, each with its name, what it adds
     * and its level.
     *
     * @return array<string, list<array{id: string, label: string}>>
     */
    private function itemChoices(): array
    {
        $groups = [];
        foreach ($this->gear->armory()->items() as $item) {
            $groups[$item->file][] = [
                'id' => $item->id,
                'label' => sprintf('%s: %s, level %d (%s)', $this->gearText->name($item), $this->gearText->adds($item), $item->level, $item->id),
            ];
        }

        return $groups;
    }

    /**
     * Log the use, carry the result to the next page and go back to the tools.
     */
    private function done(Player $admin, string $tool, ?string $value, string $kind, string $message): Response
    {
        $this->logger->info('Dev tool used', [
            'player_id' => $admin->id,
            'tool' => $tool,
            'value' => $value,
            'result' => $kind === Flash::DONE ? 'done' : $message,
        ]);
        $this->flash->set($kind, $message);

        return Response::redirect('/dev/tools');
    }

    private function admin(Request $request, \DateTimeInterface $now): ?Player
    {
        $player = $this->auth->player($request, $now);

        return $player !== null && $player->isAdmin ? $player : null;
    }
}
