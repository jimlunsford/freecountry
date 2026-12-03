<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Account\Auth;
use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\View\View;

/**
 * The front door: the poster, three beats on how the game plays, a radio intercept from the
 * content folder, and the way in. A logged-in player goes straight to town.
 */
final class HomeController
{
    public function __construct(
        private readonly View $view,
        private readonly ContentLoader $content,
        private readonly GameClock $clock,
        private readonly Auth $auth,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        if ($this->auth->player($request, $this->clock->now()) !== null) {
            return Response::redirect('/town', 302);
        }

        return Response::html($this->view->page('landing', [
            'pageTitle' => 'Free Country',
            'fullBleed' => true,
            'intercept' => $this->content->story('intercept'),
        ]));
    }
}
