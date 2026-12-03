<?php

declare(strict_types=1);

use FreeCountry\App;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Controller\HomeController;
use FreeCountry\Controller\StyleGuideController;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Http\Router;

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
    ))($request));

    // Development only. In production these addresses do not exist.
    // The style guide always reads content-sample/, so it never shows private writing.
    if ($app->config()->isDevelopment()) {
        $styleGuide = static fn (): StyleGuideController => new StyleGuideController(
            $app->view(),
            new ContentLoader($app->root() . '/content-sample'),
            $app->clock(),
            $app->root() . '/public/assets/css/app.css',
            $app->config()->testErrorButton(),
        );

        $router->get('/styleguide', static fn (Request $request): Response => $styleGuide()->show($request));
        $router->post('/styleguide', static fn (Request $request): Response => $styleGuide()->check($request));

        // Off unless app.test_error_button is true. Proves visitors see only a reference code.
        if ($app->config()->testErrorButton()) {
            $router->post('/styleguide/error', static fn (Request $request): Response => $styleGuide()->testError($request));
        }
    }
};
