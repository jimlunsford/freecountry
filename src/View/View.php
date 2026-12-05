<?php

declare(strict_types=1);

namespace FreeCountry\View;

use FreeCountry\Clock\GameClock;
use FreeCountry\Security\Csrf;

/**
 * Renders the plain PHP templates in templates/.
 *
 * Templates print values with e() and reach helpers through $view, for example
 * $view->art('scene-town', 'Town square') or $view->csrfField().
 *
 * Rule for raw output: a template may print without e() only the result of a $view
 * helper, or a variable whose name ends in "Html" that holds already-rendered markup.
 */
final class View
{
    private const TEMPLATE = '#\A[a-z0-9_-]+(?:/[a-z0-9_-]+)*\z#';

    private const LAYOUT_DEFAULTS = [
        'pageTitle' => 'Free Country',
        'activeTab' => null,
        'styles' => [],
        'fullBleed' => false,
        'ageNote' => true,
    ];

    private const SCENE_DEFAULTS = [
        'headingLevel' => 1,
        'kicker' => '',
        'hud' => [],
        'live' => false,
        'portrait' => false,
        'title' => '',
        'paragraphs' => [],
        'bodyHtml' => '',
        'actions' => [],
        'controlsHtml' => '',
    ];

    public function __construct(
        private readonly string $templateDir,
        private readonly Assets $assets,
        private readonly Art $art,
        private readonly Csrf $csrf,
        private readonly GameClock $clock,
        private readonly bool $development,
    ) {
    }

    /**
     * Render a template inside the page layout.
     *
     * The layout also reads these keys from $data:
     *   pageTitle  The page title. Default "Free Country".
     *   activeTab  The current tab on a logged-in screen, which shows the tab bar. Default null.
     *   styles     Extra stylesheets under public/assets/. Default none.
     *   fullBleed  True lets the page run edge to edge, like the landing poster. Default false.
     *   ageNote    False leaves "Ages 13 and up" out of the footer. Default true.
     *
     * @param array<string, mixed> $data
     */
    public function page(string $template, array $data = [], string $layout = 'layout'): string
    {
        $contentHtml = $this->render($template, $data);

        return $this->render($layout, ['contentHtml' => $contentHtml] + $data + self::LAYOUT_DEFAULTS);
    }

    /**
     * Render the scene card: art on a drone feed, story text, then the actions.
     *
     * Only heading, art, artAlt and either actions or controlsHtml are required. See
     * templates/partials/scene.php for every key and templates/partials/actions.php for the kinds
     * of action.
     *
     * @param array{
     *     heading: string,
     *     art: string,
     *     artAlt: string,
     *     actions?: list<array{label: string, href?: string, post?: string, name?: string, value?: string, fields?: array<string, string>, primary?: bool, disabled?: bool, note?: string}>,
     *     controlsHtml?: string,
     *     headingLevel?: int,
     *     kicker?: string,
     *     hud?: list<string>,
     *     live?: bool,
     *     portrait?: bool,
     *     title?: string,
     *     paragraphs?: list<string>,
     *     bodyHtml?: string,
     * } $scene
     */
    public function scene(array $scene): string
    {
        return $this->render('partials/scene', $scene + self::SCENE_DEFAULTS);
    }

    /**
     * Render one template, such as "home" or "partials/bar", and return the HTML.
     *
     * @param array<string, mixed> $data Becomes variables inside the template.
     */
    public function render(string $template, array $data = []): string
    {
        if (preg_match(self::TEMPLATE, $template) !== 1) {
            throw new \InvalidArgumentException(sprintf('Bad template name "%s".', $template));
        }

        $file = $this->templateDir . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException(sprintf('Template not found: %s', $template));
        }

        $data['view'] = $this;

        // A static closure keeps $this out of the template's scope.
        return (static function (string $__file, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                require $__file;
            } catch (\Throwable $exception) {
                ob_end_clean();
                throw $exception;
            }

            return (string) ob_get_clean();
        })($file, $data);
    }

    public function asset(string $path): string
    {
        return $this->assets->url($path);
    }

    public function art(string $name, string $alt, string $class = ''): string
    {
        return $this->art->img($name, $alt, $class);
    }

    public function artUrl(string $name): string
    {
        return $this->art->url($name);
    }

    /**
     * @return list<string>
     */
    public function artNames(): array
    {
        return $this->art->names();
    }

    /**
     * The hidden CSRF input. Put it inside every <form method="post">.
     */
    public function csrfField(): string
    {
        return $this->csrf->field();
    }

    public function clock(): GameClock
    {
        return $this->clock;
    }

    public function isDevelopment(): bool
    {
        return $this->development;
    }
}
