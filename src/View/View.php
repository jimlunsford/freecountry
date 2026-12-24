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

    /** The new replies' count, once asked. */
    private ?int $netAlertCount = null;

    public function __construct(
        private readonly string $templateDir,
        private readonly Assets $assets,
        private readonly Art $art,
        private readonly Csrf $csrf,
        private readonly GameClock $clock,
        private readonly bool $development,
        private readonly ?\Closure $netAlerts = null,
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
     * Render the scene card: art on a drone feed, story text, then the actions. Only the style guide
     * uses it now: the game's screens are built from the parts CLAUDE.md lists.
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

    /**
     * How many new replies wait under the logged-in player's posts, for the Safehouse tab and the
     * Radio net button (decision 78). One query a page, asked when the page shows, so a page that
     * marks replies seen first shows none. 0 with no player.
     */
    public function netAlerts(): int
    {
        if ($this->netAlertCount === null) {
            $count = $this->netAlerts !== null ? ($this->netAlerts)() : 0;
            $this->netAlertCount = is_int($count) ? max(0, $count) : 0;
        }

        return $this->netAlertCount;
    }

    /**
     * Post or reply text, escaped, with its line breaks kept as <br>. Nothing else is formatted: no
     * Markdown, no HTML (section 4).
     *
     * Borrowed from Bonumark Stream 0.8.7, _bonumark_stream/app/views/default/templates/comments.php:
     * a comment's body printed as nl2br(htmlspecialchars(...)), the text escaped first and only its
     * line breaks turned into markup.
     */
    public function postText(string $text): string
    {
        return nl2br(e($text), false);
    }
}
