<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\DailyLine;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\Town\AidStation;
use FreeCountry\Game\Town\Stash;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Support\Flash;
use FreeCountry\View\View;

/**
 * The town, the first screen after login: the player's day, Stash all, Harlan's standing order,
 * Starikov's loudspeaker line, the countdown to 0400, and the ways to patrol and the aid station.
 *
 * Both lines come from the player's game day, so they need no stored state: everyone sees the
 * same line on the same day, and it changes at 0400.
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
        private readonly ContentLoader $content,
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

        return Response::html($this->view->page('town', [
            'pageTitle' => 'Town',
            'activeTab' => 'town',
            'player' => $player,
            'state' => $state,
            'blocked' => $this->patrols->blocked($state, $latest),
            'heal' => $this->aidStation->quote($state),
            'aidBlocked' => $this->aidStation->blocked($state, $latest),
            'stashBlocked' => $this->stash->blocked($latest),
            'order' => $this->line(self::HARLAN, 'standing_orders', $state->gameDay),
            'broadcast' => $this->line(self::STARIKOV, 'loudspeaker', $state->gameDay),
            'devTools' => $this->view->isDevelopment() && $player->isAdmin,
            'flash' => $this->flash->take(),
        ] + ClockData::for($this->clock, $now)));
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
