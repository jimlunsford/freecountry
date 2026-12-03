<?php

declare(strict_types=1);

namespace FreeCountry;

use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use FreeCountry\Config\Config;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Database\Database;
use FreeCountry\Http\MatchStatus;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Http\Router;
use FreeCountry\Http\SecurityHeaders;
use FreeCountry\Security\Csrf;
use FreeCountry\Security\NativeSession;
use FreeCountry\Security\SessionStore;
use FreeCountry\Support\ErrorHandler;
use FreeCountry\Support\Logger;
use FreeCountry\View\Art;
use FreeCountry\View\Assets;
use FreeCountry\View\View;

/**
 * The application: builds services when first needed and turns a request into a response.
 *
 * Request flow:
 *   1. public/index.php calls App::main().
 *   2. Any POST must carry a valid CSRF token, or it stops here with a 403.
 *   3. The router finds the handler from config/routes.php.
 *   4. Every response gets the security headers and Cache-Control: no-store.
 *   5. Any exception becomes a logged error and a generic error page with a reference code.
 */
final class App
{
    private const ERROR_PAGES = [
        403 => ['Form expired', 'This form expired or came from another site. Go back, reload the page and try again.'],
        404 => ['Off the map', 'There is nothing at this address.'],
        405 => ['Not allowed', 'That action does not work on this page.'],
        500 => ['Signal lost', 'Something broke on our end. It has been logged. Try again in a minute.'],
    ];

    private readonly SessionStore $session;
    private readonly ErrorHandler $errors;
    private ?Router $router = null;
    private ?Balance $balance = null;
    private ?GameClock $clock = null;
    private ?ContentLoader $content = null;
    private ?Database $database = null;
    private ?Csrf $csrf = null;
    private ?View $view = null;

    public function __construct(
        private readonly string $root,
        private readonly Config $config,
        private readonly Logger $logger,
        ?SessionStore $session = null,
    ) {
        $this->session = $session ?? new NativeSession($config->bool('session.secure'));
        $this->errors = new ErrorHandler(
            $logger,
            function (string $reference): void {
                $this->errorResponse(500, $reference)->send();
            },
        );
    }

    /**
     * Entry point for web requests. Called by public/index.php.
     */
    public static function main(string $root): void
    {
        date_default_timezone_set('UTC');

        try {
            $config = (new ConfigLoader($root))->fromEnvironment();
        } catch (\Throwable $exception) {
            // No config means no log file yet, so use PHP's own error log.
            $reference = ErrorHandler::newReference();
            error_log(sprintf('[freecountry] [ref %s] Startup failed: %s', $reference, $exception->getMessage()));
            SecurityHeaders::apply(Response::html(self::plainErrorHtml(500, $reference), 500))
                ->withHeader('Cache-Control', 'no-store')
                ->send();

            return;
        }

        $app = new self($root, $config, new Logger($config->string('log.path')));
        $app->errors->register();

        $request = Request::fromGlobals();
        $app->handle($request)->send($request->method !== 'HEAD');
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->dispatch($request);
        } catch (\Throwable $exception) {
            $response = $this->errorResponse(500, $this->errors->report($exception));
        }

        return SecurityHeaders::apply($response)->withDefaultHeader('Cache-Control', 'no-store');
    }

    /**
     * The generic error page. Shows a reference code, never error details.
     */
    public function errorResponse(int $status, ?string $reference = null): Response
    {
        [$heading, $message] = self::ERROR_PAGES[$status] ?? self::ERROR_PAGES[500];

        try {
            $html = $this->view()->page('errors/error', [
                'pageTitle' => $heading,
                'status' => $status,
                'heading' => $heading,
                'message' => $message,
                'reference' => $reference,
            ]);
        } catch (\Throwable $exception) {
            $this->logger->error('The error page failed to render: ' . $exception->getMessage());
            $html = self::plainErrorHtml($status, $reference);
        }

        return Response::html($html, $status);
    }

    public function root(): string
    {
        return $this->root;
    }

    public function config(): Config
    {
        return $this->config;
    }

    public function logger(): Logger
    {
        return $this->logger;
    }

    public function balance(): Balance
    {
        return $this->balance ??= Balance::load($this->root . '/config/balance.php');
    }

    public function clock(): GameClock
    {
        return $this->clock ??= GameClock::fromBalance($this->balance());
    }

    public function content(): ContentLoader
    {
        return $this->content ??= ContentLoader::fromConfig($this->config, $this->root);
    }

    public function db(): Database
    {
        return $this->database ??= Database::fromConfig($this->config);
    }

    public function csrf(): Csrf
    {
        return $this->csrf ??= new Csrf($this->session);
    }

    public function view(): View
    {
        if ($this->view === null) {
            $assets = new Assets($this->root . '/public');
            $this->view = new View(
                $this->root . '/templates',
                $assets,
                new Art($assets, $this->logger),
                $this->csrf(),
                $this->clock(),
                $this->config->isDevelopment(),
            );
        }

        return $this->view;
    }

    public function router(): Router
    {
        if ($this->router === null) {
            $register = require $this->root . '/config/routes.php';
            if (!$register instanceof \Closure) {
                throw new \RuntimeException('config/routes.php must return a function.');
            }

            $router = new Router();
            $register($router, $this);
            $this->router = $router;
        }

        return $this->router;
    }

    private function dispatch(Request $request): Response
    {
        if (!$request->isSafeMethod()) {
            $token = $request->postString(Csrf::FIELD) ?? $request->header(Csrf::HEADER);
            if (!$this->csrf()->isValid($token)) {
                return $this->errorResponse(403);
            }
        }

        $match = $this->router()->match($request->method, $request->path);

        return match ($match->status) {
            MatchStatus::Found => $match->respond($request),
            MatchStatus::NotFound => $this->errorResponse(404),
            MatchStatus::MethodNotAllowed => $this->errorResponse(405)
                ->withHeader('Allow', implode(', ', $match->allowedMethods)),
        };
    }

    /**
     * A bare error page for when the normal one cannot render. No templates, no services.
     */
    private static function plainErrorHtml(int $status, ?string $reference): string
    {
        [$heading, $message] = self::ERROR_PAGES[$status] ?? self::ERROR_PAGES[500];
        $referenceLine = $reference === null ? '' : '<p>Reference: <code>' . e($reference) . '</code></p>';

        return '<!doctype html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . e($heading) . ' | Free Country</title>'
            . '<link rel="stylesheet" href="/assets/css/app.css"></head>'
            . '<body><main class="shell error-plain"><h1>' . e($heading) . '</h1>'
            . '<p>' . e($message) . '</p>' . $referenceLine . '</main></body></html>';
    }
}
