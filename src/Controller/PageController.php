<?php

declare(strict_types=1);

namespace FreeCountry\Controller;

use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\View\View;

/**
 * Plain pages: About, Terms and Privacy.
 */
final class PageController
{
    private const PAGES = [
        'about' => 'About',
        'terms' => 'Terms',
        'privacy' => 'Privacy',
    ];

    public function __construct(private readonly View $view)
    {
    }

    public function show(string $page, Request $request): Response
    {
        $title = self::PAGES[$page] ?? throw new \InvalidArgumentException(sprintf('No page "%s".', $page));

        return Response::html($this->view->page('pages/' . $page, ['pageTitle' => $title]));
    }
}
