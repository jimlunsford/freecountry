<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Clock\GameClock;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\View\View;

/**
 * The front door: a title scene with the intro text from the content folder.
 */
final class HomeController
{
    public function __construct(
        private readonly View $view,
        private readonly ContentLoader $content,
        private readonly GameClock $clock,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $now = $this->clock->now();

        return Response::html($this->view->page('home', [
            'pageTitle' => 'Free Country',
            'intro' => $this->content->story('intro'),
            'feedTime' => $this->clock->time($now),
            'feedZone' => $this->clock->zoneLabel($now),
        ]));
    }
}
