<?php

declare(strict_types=1);

use FreeCountry\App;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Controller\AidStationController;
use FreeCountry\Controller\DevToolsController;
use FreeCountry\Controller\EnlistController;
use FreeCountry\Controller\GearController;
use FreeCountry\Controller\HomeController;
use FreeCountry\Controller\LoginController;
use FreeCountry\Controller\PageController;
use FreeCountry\Controller\PatrolController;
use FreeCountry\Controller\ResetController;
use FreeCountry\Controller\SafehouseController;
use FreeCountry\Controller\ShopController;
use FreeCountry\Controller\StyleGuideController;
use FreeCountry\Controller\TownController;
use FreeCountry\Controller\VerifyController;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Http\Router;
use FreeCountry\View\GearText;
use FreeCountry\View\PatrolText;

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

    // Logged in.
    $router->get('/town', static fn (Request $request): Response => (new TownController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->playerStates(),
        $app->patrols(),
        $app->aidStation(),
        $app->stash(),
        $app->content(),
        $app->flash(),
    ))($request));

    // Patrols, events and fights.
    $patrol = static fn (): PatrolController => new PatrolController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->playerStates(),
        $app->patrols(),
        new PatrolText($app->content(), $app->clock()),
        new GearText($app->content(), $app->patrols()->combat()->rules()),
        $app->flash(),
    );
    $router->get('/patrol', static fn (Request $request): Response => $patrol()->show($request));
    $router->post('/patrol', static fn (Request $request): Response => $patrol()->start($request));
    $router->post('/patrol/choice', static fn (Request $request): Response => $patrol()->choose($request));
    $router->post('/patrol/move', static fn (Request $request): Response => $patrol()->move($request));
    $router->get('/patrol/result', static fn (Request $request): Response => $patrol()->result($request));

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
    $router->get('/gear', static fn (Request $request): Response => $gear()->show($request));
    $router->get('/gear/swap', static fn (Request $request): Response => $gear()->swap($request));
    $router->post('/gear/wear', static fn (Request $request): Response => $gear()->wear($request));
    $router->post('/gear/take-off', static fn (Request $request): Response => $gear()->takeOff($request));
    $router->get('/gear/leave', static fn (Request $request): Response => $gear()->confirmLeave($request));
    $router->post('/gear/leave', static fn (Request $request): Response => $gear()->leave($request));
    $router->post('/gear/drop', static fn (Request $request): Response => $gear()->takeDrop($request));

    // The aid station.
    $aidStation = static fn (): AidStationController => new AidStationController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->playerStates(),
        $app->patrols(),
        $app->aidStation(),
        $app->content(),
        $app->flash(),
    );
    $router->get('/aid-station', static fn (Request $request): Response => $aidStation()->show($request));
    $router->post('/aid-station/heal', static fn (Request $request): Response => $aidStation()->heal($request));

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
    $router->get('/shop', static fn (Request $request): Response => $shop()->show($request));
    $router->post('/shop/buy', static fn (Request $request): Response => $shop()->buy($request));
    $router->post('/shop/sell', static fn (Request $request): Response => $shop()->sell($request));

    // The safehouse and its stash.
    $safehouse = static fn (): SafehouseController => new SafehouseController(
        $app->view(),
        $app->clock(),
        $app->auth(),
        $app->playerStates(),
        $app->patrols(),
        $app->stash(),
        $app->content(),
        $app->flash(),
    );
    $router->get('/safehouse', static fn (Request $request): Response => $safehouse()->show($request));
    $router->post('/safehouse/stash-all', static fn (Request $request): Response => $safehouse()->stashAll($request));
    $router->post('/safehouse/stash', static fn (Request $request): Response => $safehouse()->stashSome($request));
    $router->post('/safehouse/take-out', static fn (Request $request): Response => $safehouse()->takeOut($request));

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
            new GearText($app->content(), $app->patrols()->combat()->rules()),
            $app->flash(),
            $app->logger(),
            static fn (): Response => $app->errorResponse(404),
        );
        $router->get('/dev/tools', static fn (Request $request): Response => $devTools()->show($request));
        $router->post('/dev/tools', static fn (Request $request): Response => $devTools()->use($request));
    }
};
