<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Clock\GameClock;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\View\View;

/**
 * The first screen after login. A placeholder until the town opens in Phase 2.
 */
final class TownController
{
    public function __construct(
        private readonly View $view,
        private readonly GameClock $clock,
        private readonly Auth $auth,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $now = $this->clock->now();
        $player = $this->auth->player($request, $now);
        if ($player === null) {
            return Response::redirect('/login', 302);
        }

        return Response::html($this->view->page('town', [
            'pageTitle' => 'Town',
            'activeTab' => 'town',
            'player' => $player,
            'feedTime' => $this->clock->time($now),
            'feedZone' => $this->clock->zoneLabel($now),
        ]));
    }
}
