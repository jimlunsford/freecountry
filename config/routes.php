<?php

declare(strict_types=1);

use FreeCountry\App;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Controller\AidStationController;
use FreeCountry\Controller\BriefingController;
use FreeCountry\Controller\DevNetController;
use FreeCountry\Controller\DevToolsController;
use FreeCountry\Controller\EnlistController;
use FreeCountry\Controller\GearController;
use FreeCountry\Controller\HomeController;
use FreeCountry\Controller\InvasionNightController;
use FreeCountry\Controller\LoginController;
use FreeCountry\Controller\NetController;
use FreeCountry\Controller\NightGate;
use FreeCountry\Controller\PageController;
use FreeCountry\Controller\PatrolController;
use FreeCountry\Controller\ResetController;
use FreeCountry\Controller\RunController;
use FreeCountry\Controller\SafehouseController;
use FreeCountry\Controller\SecondWindController;
use FreeCountry\Controller\ShopController;
use FreeCountry\Controller\StyleGuideController;
use FreeCountry\Controller\TownController;
use FreeCountry\Controller\VerifyController;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Http\Router;
use FreeCountry\View\GearText;
use FreeCountry\View\NetText;
use FreeCountry\View\PatrolText;
use FreeCountry\View\RunText;
use FreeCountry\View\StoryText;

/**
 * Every address the game answers. Handlers stay thin: build a controller, call it.
 *
 * Controllers are built only when their route matches, so a page never pays for
 * services it does not use.
 */
return static function (Router $router, App $app): void {
    $router->get('/', static fn (Request $request): Response => (new HomeController(
        $app->view(),
        $app->content(),
        $app->clock(),
        $app->auth(),
    ))($request));

    // Plain pages.
    $pages = static fn (): PageController => new PageController($app->view());
    foreach (['about', 'terms', 'privacy'] as $page) {
        $router->get('/' . $page, static fn (Request $request): Response => $pages()->show($page, $request));
    }

    // Sign-up.
    $enlist = static fn (): EnlistController => new EnlistController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->signUp(),
        $app->accounts(),
        $app->players(),
        $app->passwordPolicy(),
        $app->playerNames(),
        $app->session(),
        $app->flash(),
        $app->content(),
        $app->config()->secureCookies(),
    );
    $router->get('/enlist', static fn (Request $request): Response => $enlist()->show($request));
    $router->post('/enlist', static fn (Request $request): Response => $enlist()->submit($request));
    $router->get('/enlist/stop', static fn (Request $request): Response => $enlist()->stop($request));

    // Confirming the email address.
    $verify = static fn (): VerifyController => new VerifyController(
        $app->view(),
        $app->clock(),
        $app->accounts(),
        $app->session(),
        $app->flash(),
    );
    $router->get('/check-email', static fn (Request $request): Response => $verify()->checkEmail($request));
    $router->post('/check-email', static fn (Request $request): Response => $verify()->resend($request));
    $router->get('/verify', static fn (Request $request): Response => $verify()->show($request));
    $router->post('/verify', static fn (Request $request): Response => $verify()->confirm($request));

    // Logging in and out.
    $login = static fn (): LoginController => new LoginController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->accounts(),
        $app->session(),
        $app->flash(),
    );
    $router->get('/login', static fn (Request $request): Response => $login()->show($request));
    $router->post('/login', static fn (Request $request): Response => $login()->submit($request));
    $router->post('/logout', static fn (Request $request): Response => $login()->logout($request));

    // Forgot password.
    $reset = static fn (): ResetController => new ResetController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->accounts(),
        $app->passwordPolicy(),
        $app->session(),
        $app->flash(),
    );
    $router->get('/forgot', static fn (Request $request): Response => $reset()->forgot($request));
    $router->post('/forgot', static fn (Request $request): Response => $reset()->requestLink($request));
    $router->get('/reset', static fn (Request $request): Response => $reset()->show($request));
    $router->post('/reset', static fn (Request $request): Response => $reset()->submit($request));

    // Logged in. Invasion night comes first: until it is done, every route wrapped in $afterNight
    // sends a logged-in player back to it (decision 55).
    $afterNight = static fn (\Closure $handler): NightGate => new NightGate($app, $handler);

    $night = static fn (): InvasionNightController => new InvasionNightController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->invasionNight(),
        $app->stories(),
        $app->catalog(),
        new PatrolText($app->content(), $app->clock()),
        new StoryText($app->content()),
        $app->flash(),
    );
    $router->get('/invasion-night', static fn (Request $request): Response => $night()->show($request));
    $router->post('/invasion-night', static fn (Request $request): Response => $night()->next($request));
    $router->post('/invasion-night/move', static fn (Request $request): Response => $night()->move($request));

    $router->get('/town', $afterNight(static fn (Request $request): Response => (new TownController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->playerStates(),
        $app->patrols(),
        $app->aidStation(),
        $app->stash(),
        $app->boards(),
        $app->bossRuns(),
        $app->content(),
        new StoryText($app->content()),
        new RunText($app->content(), $app->stories()->rules()),
        $app->boardText(),
        $app->flash(),
    ))($request)));

    // The second wind: used while out until 0400 after a loss, from the town, the aid station or the
    // loss's result.
    $router->post('/second-wind', $afterNight(static fn (Request $request): Response => (new SecondWindController(
        $app->clock(),
        $app->auth(),
        $app->secondWinds(),
        $app->boardText(),
        $app->flash(),
    ))->use($request)));

    // Harlan's briefings: open the one that is due, then read it card by card, or replay one.
    $briefing = static fn (): BriefingController => new BriefingController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->briefings(),
        $app->stories(),
        new StoryText($app->content()),
        $app->content(),
        $app->flash(),
    );
    $router->post('/briefing', $afterNight(static fn (Request $request): Response => $briefing()->open($request)));
    $router->get('/briefing', $afterNight(static fn (Request $request): Response => $briefing()->show($request)));

    // The boss runs: Bakalar, then City Hall. Their win cards and the closing card replay for free.
    $run = static fn (): RunController => new RunController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->playerStates(),
        $app->bossRuns(),
        $app->catalog(),
        $app->boards(),
        new PatrolText($app->content(), $app->clock()),
        new StoryText($app->content()),
        new RunText($app->content(), $app->stories()->rules()),
        new GearText($app->content(), $app->patrols()->combat()->rules()),
        $app->boardText(),
        $app->content(),
        $app->flash(),
    );
    $router->get('/run', $afterNight(static fn (Request $request): Response => $run()->show($request)));
    $router->post('/run/start', $afterNight(static fn (Request $request): Response => $run()->start($request)));
    $router->post('/run/next', $afterNight(static fn (Request $request): Response => $run()->next($request)));
    $router->post('/run/move', $afterNight(static fn (Request $request): Response => $run()->move($request)));
    $router->post('/run/gear', $afterNight(static fn (Request $request): Response => $run()->gear($request)));
    $router->get('/run/won', $afterNight(static fn (Request $request): Response => $run()->won($request)));
    $router->get('/run/closing', $afterNight(static fn (Request $request): Response => $run()->closing($request)));

    // Patrols, events and fights.
    $patrol = static fn (): PatrolController => new PatrolController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->playerStates(),
        $app->patrols(),
        new PatrolText($app->content(), $app->clock()),
        new GearText($app->content(), $app->patrols()->combat()->rules()),
        new StoryText($app->content()),
        $app->boards(),
        $app->boardText(),
        $app->flash(),
    );
    $router->get('/patrol', $afterNight(static fn (Request $request): Response => $patrol()->show($request)));
    $router->post('/patrol', $afterNight(static fn (Request $request): Response => $patrol()->start($request)));
    $router->post('/patrol/choice', $afterNight(static fn (Request $request): Response => $patrol()->choose($request)));
    $router->post('/patrol/move', $afterNight(static fn (Request $request): Response => $patrol()->move($request)));
    $router->get('/patrol/result', $afterNight(static fn (Request $request): Response => $patrol()->result($request)));

    // The Gear tab, and a win's drop.
    $gear = static fn (): GearController => new GearController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->playerStates(),
        $app->patrols(),
        $app->playerGear(),
        new GearText($app->content(), $app->patrols()->combat()->rules()),
        $app->flash(),
    );
    $router->get('/gear', $afterNight(static fn (Request $request): Response => $gear()->show($request)));
    $router->get('/gear/swap', $afterNight(static fn (Request $request): Response => $gear()->swap($request)));
    $router->post('/gear/wear', $afterNight(static fn (Request $request): Response => $gear()->wear($request)));
    $router->post('/gear/take-off', $afterNight(static fn (Request $request): Response => $gear()->takeOff($request)));
    $router->get('/gear/leave', $afterNight(static fn (Request $request): Response => $gear()->confirmLeave($request)));
    $router->post('/gear/leave', $afterNight(static fn (Request $request): Response => $gear()->leave($request)));
    $router->post('/gear/drop', $afterNight(static fn (Request $request): Response => $gear()->takeDrop($request)));

    // The aid station.
    $aidStation = static fn (): AidStationController => new AidStationController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->playerStates(),
        $app->patrols(),
        $app->aidStation(),
        $app->boards(),
        $app->content(),
        $app->boardText(),
        $app->flash(),
    );
    $router->get('/aid-station', $afterNight(static fn (Request $request): Response => $aidStation()->show($request)));
    $router->post('/aid-station/heal', $afterNight(static fn (Request $request): Response => $aidStation()->heal($request)));

    // Dutch's shop, the town's scavenger.
    $shop = static fn (): ShopController => new ShopController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->playerStates(),
        $app->patrols(),
        $app->shop(),
        new GearText($app->content(), $app->patrols()->combat()->rules()),
        $app->content(),
        $app->flash(),
    );
    $router->get('/shop', $afterNight(static fn (Request $request): Response => $shop()->show($request)));
    $router->post('/shop/buy', $afterNight(static fn (Request $request): Response => $shop()->buy($request)));
    $router->post('/shop/sell', $afterNight(static fn (Request $request): Response => $shop()->sell($request)));

    // The safehouse and its stash.
    $safehouse = static fn (): SafehouseController => new SafehouseController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->playerStates(),
        $app->patrols(),
        $app->stash(),
        $app->boards(),
        $app->content(),
        new StoryText($app->content()),
        $app->boardText(),
        $app->flash(),
    );
    $router->get('/safehouse', $afterNight(static fn (Request $request): Response => $safehouse()->show($request)));
    $router->post('/safehouse/stash-all', $afterNight(static fn (Request $request): Response => $safehouse()->stashAll($request)));
    $router->post('/safehouse/stash', $afterNight(static fn (Request $request): Response => $safehouse()->stashSome($request)));
    $router->post('/safehouse/take-out', $afterNight(static fn (Request $request): Response => $safehouse()->takeOut($request)));

    // The radio net, with its own screen (decision 86): posts, replies, reactions, follows and each
    // player's page.
    $net = static fn (): NetController => new NetController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->net(),
        new NetText($app->content(), $app->catalog()->net()),
        $app->players(),
        $app->flash(),
        static fn (): Response => $app->errorResponse(404),
    );
    $router->get('/net', $afterNight(static fn (Request $request): Response => $net()->show($request)));
    $router->post('/net/post', $afterNight(static fn (Request $request): Response => $net()->post($request)));
    $router->get('/net/post/{id:\d+}', $afterNight(static fn (Request $request, array $params): Response => $net()->thread($request, $params)));
    $router->post('/net/post/{id:\d+}/reply', $afterNight(static fn (Request $request, array $params): Response => $net()->reply($request, $params)));
    $router->post('/net/post/{id:\d+}/react', $afterNight(static fn (Request $request, array $params): Response => $net()->react($request, $params)));
    $router->get('/net/post/{id:\d+}/delete', $afterNight(static fn (Request $request, array $params): Response => $net()->confirmDelete($request, $params)));
    $router->post('/net/post/{id:\d+}/delete', $afterNight(static fn (Request $request, array $params): Response => $net()->delete($request, $params)));
    $router->get('/net/player/{id:\d+}', $afterNight(static fn (Request $request, array $params): Response => $net()->player($request, $params)));
    $router->post('/net/player/{id:\d+}/follow', $afterNight(static fn (Request $request, array $params): Response => $net()->follow($request, $params)));

    // Development only. In production these addresses do not exist.
    // The style guide always reads content-sample/, so it never shows private writing.
    if ($app->config()->isDevelopment()) {
        $styleGuide = static fn (): StyleGuideController => new StyleGuideController(
            $app->view(),
            new ContentLoader($app->root() . '/content-sample'),
            $app->clock(),
            PlayerRules::fromBalance($app->balance()),
            $app->armory(),
            $app->patrols()->combat()->rules(),
            BoardRules::fromBalance($app->balance(), $app->catalog()->story()),
            $app->catalog()->story()->secondWind ?? throw new \LogicException('config/story.php names no second wind file.'),
            $app->root() . '/public/assets/css/app.css',
            $app->config()->testErrorButton(),
        );

        $router->get('/styleguide', static fn (Request $request): Response => $styleGuide()->show($request));
        $router->post('/styleguide', static fn (Request $request): Response => $styleGuide()->check($request));

        // Off unless app.test_error_button is true. Proves visitors see only a reference code.
        if ($app->config()->testErrorButton()) {
            $router->post('/styleguide/error', static fn (Request $request): Response => $styleGuide()->testError($request));
        }

        // The dev tools, for admins only. Anyone else gets the 404 page.
        $devTools = static fn (): DevToolsController => new DevToolsController(
            $app->view(),
            $app->clock(),
            $app->auth(),
            $app->playerStates(),
            $app->patrols(),
            $app->playerGear(),
            $app->stories(),
            $app->boards(),
            $app->bossRuns(),
            new GearText($app->content(), $app->patrols()->combat()->rules()),
            $app->boardText(),
            $app->flash(),
            $app->logger(),
            static fn (): Response => $app->errorResponse(404),
        );
        $router->get('/dev/tools', static fn (Request $request): Response => $devTools()->show($request));
        $router->post('/dev/tools', static fn (Request $request): Response => $devTools()->use($request));

        // The radio net's dev tools, for admins only, like the others.
        $devNet = static fn (): DevNetController => new DevNetController(
            $app->view(),
            $app->clock(),
            $app->auth(),
            $app->net(),
            $app->eventPosts(),
            $app->players(),
            $app->playerStates(),
            new NetText($app->content(), $app->catalog()->net()),
            $app->flash(),
            $app->logger(),
            static fn (): Response => $app->errorResponse(404),
        );
        $router->get('/dev/net', static fn (Request $request): Response => $devNet()->show($request));
        $router->post('/dev/net', static fn (Request $request): Response => $devNet()->use($request));
    }
};
