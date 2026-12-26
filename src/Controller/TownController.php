<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\DailyLine;
use FreeCountry\Game\Patrol\Patrol;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\Patrol\Refusal;
use FreeCountry\Game\PlayerState;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Story\BossRuns;
use FreeCountry\Game\Story\PlayerStory;
use FreeCountry\Game\Story\RunRefusal;
use FreeCountry\Game\Town\AidStation;
use FreeCountry\Game\Town\Stash;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\BoardText;
use FreeCountry\View\RunText;
use FreeCountry\View\StoryText;
use FreeCountry\View\View;

/**
 * The town, the first screen after login once invasion night is done: the player's day, Stash all,
 * Harlan's orders, Starikov's loudspeaker line, the countdown to 0400, and the ways to patrol, the
 * aid station, Dutch's shop and the safehouse board, with how many of the day's jobs are done.
 * While the player is out until 0400 after a loss, the second wind's button shows here too.
 *
 * The standing order and the loudspeaker line come from the player's game day, so they need no
 * stored state: everyone sees the same line on the same day, and it changes at 0400. Harlan's
 * current order comes from the last briefing the player had, then from the Bakalar win. When a
 * briefing is due, the standing order becomes the button that opens it.
 *
 * The boss button shows one run at a time: Bakalar once the last briefing is had, then City Hall.
 * Ready, it sits with the other things to do. Off, it sits under Harlan's orders with what it waits
 * on (decision 48). The town follows each player's story: after Bakalar the loudspeaker plays its own
 * set and the art changes. Once City Hall is beaten, Columbus is free for that player: the town's
 * lines take the loudspeaker's place, Harlan's standing orders come from the freed set, his current
 * order goes away, the art changes again, and the closing card's label shows as a button that's off.
 */
final class TownController
{
    /** Dialogue ids. Each also seeds its own shuffled order. */
    private const HARLAN = 'harlan';

    private const STARIKOV = 'starikov';

    /** The loudspeaker after Bakalar. */
    private const AFTER_BAKALAR = 'after-bakalar';

    /** The freed town's lines and Harlan's freed standing orders, after City Hall. */
    private const TOWN_FREED = 'town-freed';

    private const ORDERS_FREED = 'orders-freed';

    /** The town's art and its words, by how far the player's story has come. */
    private const ART = [
        'occupied' => ['scene-town', 'A small town at dusk. Smoke rises behind the rooftops.'],
        'after-bakalar' => ['scene-town-after-bakalar', 'The town at dusk. Less smoke rises behind the rooftops.'],
        'freed' => ['scene-town-freed', 'The town at first light. No smoke over the rooftops.'],
    ];

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly AidStation $aidStation,
        private readonly Stash $stash,
        private readonly Boards $boards,
        private readonly BossRuns $runs,
        private readonly ContentLoader $content,
        private readonly StoryText $storyText,
        private readonly RunText $runText,
        private readonly BoardText $boardText,
        private readonly Flash $flash,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        $state = $this->states->current($player->id, $now);
        $latest = $this->patrols->latest($player->id);
        $story = $this->patrols->stories()->current($player->id);
        $blocked = $this->patrols->blocked($state, $latest, $story);
        $board = $this->boards->current($player->id, $state->gameDay);
        $rules = $this->patrols->stories()->rules();
        [$art, $artAlt] = self::ART[match (true) {
            $rules->freed($story) => 'freed',
            $story->bakalarBeaten => 'after-bakalar',
            default => 'occupied',
        }];

        return Response::html($this->view->page('town', [
            'pageTitle' => 'Town',
            'activeTab' => 'town',
            'player' => $player,
            'state' => $state,
            'blocked' => $blocked,
            'heal' => $this->aidStation->quote($state),
            'aidBlocked' => $this->aidStation->blocked($state, $latest),
            'stashBlocked' => $this->stash->blocked($state, $latest),
            'orders' => $this->orders($state, $latest, $story, $blocked),
            'broadcast' => $this->broadcast($story, $state->gameDay),
            'art' => $art,
            'artAlt' => $artAlt,
            'board' => ['name' => $this->boardText->name(), 'done' => $board->doneCount(), 'jobs' => count($board->jobs)],
            'boardNews' => SafehouseController::news($this->flash, $this->boardText, $state->gameDay),
            'wind' => $this->boardText->windPanel($state, $board, 'town'),
            'devTools' => $this->view->isDevelopment() && $player->isAdmin,
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    /**
     * Harlan's panel: the standing order for the game day, from the freed set once Columbus is free,
     * the current order, the briefing that is due, if one is, the boss button, and the closing card's
     * label once Columbus is free.
     *
     * @return array{speaker: string, standing: string, current: string|null, due: array{story: int, briefing: int, note: string|null}|null, run: array{label: string, href?: string, post?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}|null, closing: string|null}
     */
    private function orders(PlayerState $state, ?Patrol $latest, PlayerStory $story, ?Refusal $blocked): array
    {
        $rules = $this->patrols->stories()->rules();
        $freed = $rules->freed($story);
        $standing = $this->line($freed ? self::ORDERS_FREED : self::HARLAN, 'standing_orders', $state->gameDay);
        $current = $rules->currentOrderFile($story);
        $due = $rules->dueBriefing($story, $state->level);

        return [
            'speaker' => $standing['speaker'],
            'standing' => $standing['line'],
            'current' => $current === null ? null : $this->storyText->order($current),
            'due' => $due === null ? null : [
                'story' => $story->serial,
                'briefing' => $due,
                // A fight or an event must end before Harlan's door opens: the button says which.
                'note' => ($latest !== null && $latest->isOpen() || $state->runOpen) && $blocked !== null ? $blocked->note() : null,
            ],
            'run' => $this->runButton($state, $latest, $story),
            'closing' => $freed ? $this->runText->closingLabel() : null,
        ];
    }

    /**
     * The boss button: back to the run while one is open or its boss gear waits, the run the town
     * shows, ready to start, or off with what it waits on. Null when there is no run to show.
     *
     * @return array{label: string, href?: string, post?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}|null
     */
    private function runButton(PlayerState $state, ?Patrol $latest, PlayerStory $story): ?array
    {
        $current = $this->runs->current($state->playerId);
        if ($current !== null && ($current->isOpen() || $current->gearWaiting())) {
            $on = $this->runs->run($current->runId);

            return [
                'label' => $on === null ? 'Boss run' : RunText::name($on),
                'href' => '/run',
                'primary' => true,
                'note' => $current->isOpen() ? 'Run in progress' : 'Boss gear waiting',
            ];
        }

        $run = $this->runs->rules()->townRun($story);
        if ($run === null) {
            return null;
        }
        $label = RunText::name($run);

        return match ($refusal = $this->runs->blocked($state, $latest, $story, $current, $run)) {
            null => [
                'label' => $label,
                'post' => '/run/start',
                'fields' => ['run' => $run->id, 'serial' => (string) ($current->serial ?? 0)],
                'primary' => true,
                'note' => 'Uses a patrol',
            ],
            RunRefusal::NotOpen => [
                'label' => $label,
                'disabled' => true,
                'note' => $this->runText->waits($this->runs->rules()->runWaits($story, $state->level, $run), $run),
            ],
            default => ['label' => $label, 'disabled' => true, 'note' => $refusal->note()],
        };
    }

    /**
     * The voice under Harlan's: the loudspeaker for the game day, from the after-Bakalar set once
     * Bakalar is beaten, and the town's own lines once Columbus is free.
     *
     * @return array{title: string, speaker: string, line: string, art: string}
     */
    private function broadcast(PlayerStory $story, string $day): array
    {
        $rules = $this->patrols->stories()->rules();

        return match (true) {
            $rules->freed($story) => ['title' => 'Around town', 'art' => 'icon-town'] + $this->line(self::TOWN_FREED, 'town', $day),
            $story->bakalarBeaten => ['title' => 'Loudspeaker', 'art' => 'portrait-starikov'] + $this->line(self::AFTER_BAKALAR, 'loudspeaker', $day),
            default => ['title' => 'Loudspeaker', 'art' => 'portrait-starikov'] + $this->line(self::STARIKOV, 'loudspeaker', $day),
        };
    }

    /**
     * @return array{speaker: string, line: string}
     */
    private function line(string $id, string $key, string $day): array
    {
        return [
            'speaker' => $this->content->dialogue($id)['speaker'],
            'line' => DailyLine::pick($this->content->dialogueLines($id, $key), $day, $id),
        ];
    }
}
