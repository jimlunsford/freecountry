<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\App;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;

/**
 * Invasion night comes first (decision 55). Until a player has played it, the town and every game
 * screen behind it send them back to it, every new player and every player from before Phase 4
 * alike. A visitor who isn't logged in passes through, and the page sends them to log in.
 *
 * config/routes.php wraps each of those routes in a gate. It reads the player's story only when
 * its route matches, so other pages never pay for it.
 */
final class NightGate
{
    /**
     * @param \Closure(Request, array<string, string>): Response $handler The route's own handler.
     */
    public function __construct(
        private readonly App $app,
        private readonly \Closure $handler,
    ) {
    }

    /**
     * The route's page, or a redirect to invasion night.
     *
     * @param array<string, string> $params Values taken from the path.
     */
    public function __invoke(Request $request, array $params = []): Response
    {
        $player = $this->app->auth()->player($request, $this->app->clock()->now());
        if ($player !== null && !$this->app->stories()->current($player->id)->nightDone) {
            return Response::redirect('/invasion-night', $request->isSafeMethod() ? 302 : 303);
        }

        return ($this->handler)($request, $params);
    }
}
