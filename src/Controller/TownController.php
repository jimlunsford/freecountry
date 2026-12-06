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
use FreeCountry\Game\Story\PlayerStory;
use FreeCountry\Game\Town\AidStation;
use FreeCountry\Game\Town\Stash;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\BoardText;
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
 * current order comes from the last briefing the player had. When a briefing is due, the standing
 * order becomes the button that opens it.
 */
final class TownController
{
    /** Dialogue ids. Each also seeds its own shuffled order. */
    private const HARLAN = 'harlan';

    private const STARIKOV = 'starikov';

    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
        private readonly PlayerStates $states,
        private readonly Patrols $patrols,
        private readonly AidStation $aidStation,
        private readonly Stash $stash,
        private readonly Boards $boards,
        private readonly ContentLoader $content,
        private readonly StoryText $storyText,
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

        return Response::html($this->view->page('town', [
            'pageTitle' => 'Town',
            'activeTab' => 'town',
            'player' => $player,
            'state' => $state,
            'blocked' => $blocked,
            'heal' => $this->aidStation->quote($state),
            'aidBlocked' => $this->aidStation->blocked($state, $latest),
            'stashBlocked' => $this->stash->blocked($latest),
            'orders' => $this->orders($state, $latest, $story, $blocked),
            'broadcast' => $this->line(self::STARIKOV, 'loudspeaker', $state->gameDay),
            'board' => ['name' => $this->boardText->name(), 'done' => $board->doneCount(), 'jobs' => count($board->jobs)],
            'boardNews' => SafehouseController::news($this->flash, $this->boardText, $state->gameDay),
            'wind' => $this->boardText->windPanel($state, $board, 'town'),
            'devTools' => $this->view->isDevelopment() && $player->isAdmin,
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
    }

    /**
     * Harlan's panel: the standing order for the game day, the current order from the last briefing
     * had, the briefing that is due, if one is, and whether Bakalar's button shows.
     *
     * @return array{speaker: string, standing: string, current: string|null, due: array{story: int, briefing: int, note: string|null}|null, bakalar: bool}
     */
    private function orders(PlayerState $state, ?Patrol $latest, PlayerStory $story, ?Refusal $blocked): array
    {
        $rules = $this->patrols->stories()->rules();
        $standing = $this->line(self::HARLAN, 'standing_orders', $state->gameDay);
        $current = $rules->currentOrder($story);
        $due = $rules->dueBriefing($story, $state->level);

        return [
            'speaker' => $standing['speaker'],
            'standing' => $standing['line'],
            'current' => $current === null ? null : $this->storyText->order($rules->briefingId($current)),
            'due' => $due === null ? null : [
                'story' => $story->serial,
                'briefing' => $due,
                // A fight or an event must end before Harlan's door opens: the button says which.
                'note' => $latest !== null && $latest->isOpen() && $blocked !== null ? $blocked->note() : null,
            ],
            'bakalar' => $rules->bakalarOpen($story) && !$story->bakalarBeaten,
        ];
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
