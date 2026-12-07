<?php

declare(strict_types=1);

namespace FreeCountry;

use FreeCountry\Account\Accounts;
use FreeCountry\Account\Auth;
use FreeCountry\Account\CommonPasswords;
use FreeCountry\Account\EmailTokens;
use FreeCountry\Account\InviteCodes;
use FreeCountry\Account\LoginThrottle;
use FreeCountry\Account\PasswordPolicy;
use FreeCountry\Account\PlayerName;
use FreeCountry\Account\Players;
use FreeCountry\Account\PwnedPasswords;
use FreeCountry\Account\RateLimiter;
use FreeCountry\Account\RememberTokens;
use FreeCountry\Account\SignUp;
use FreeCountry\Account\WordFilter;
use FreeCountry\Balance\Balance;
use FreeCountry\Clock\GameClock;
use FreeCountry\Config\Config;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Database\Database;
use FreeCountry\Design\Palette;
use FreeCountry\Game\Board\BoardRules;
use FreeCountry\Game\Board\Boards;
use FreeCountry\Game\Board\SecondWinds;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Dice;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\PlayerGear;
use FreeCountry\Game\Patrol\PatrolRules;
use FreeCountry\Game\Patrol\Patrols;
use FreeCountry\Game\PlayerStates;
use FreeCountry\Game\RandomDice;
use FreeCountry\Game\Shop\Shop;
use FreeCountry\Game\Shop\ShopRules;
use FreeCountry\Game\Story\BossRules;
use FreeCountry\Game\Story\BossRuns;
use FreeCountry\Game\Story\Briefings;
use FreeCountry\Game\Story\GuidedFight;
use FreeCountry\Game\Story\InvasionNight;
use FreeCountry\Game\Story\Stories;
use FreeCountry\Game\Story\StoryRules;
use FreeCountry\Game\Town\AidStation;
use FreeCountry\Game\Town\Stash;
use FreeCountry\Http\CurlHttpClient;
use FreeCountry\Http\HttpClient;
use FreeCountry\Http\MatchStatus;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Http\Router;
use FreeCountry\Http\SecurityHeaders;
use FreeCountry\Mail\AccountEmails;
use FreeCountry\Mail\LogMailer;
use FreeCountry\Mail\Mailer;
use FreeCountry\Mail\Outbox;
use FreeCountry\Mail\SmtpMailer;
use FreeCountry\Net\EventPosts;
use FreeCountry\Net\LinkFilter;
use FreeCountry\Net\Net;
use FreeCountry\Net\NetRules;
use FreeCountry\Net\Posts;
use FreeCountry\Security\Csrf;
use FreeCountry\Security\NativeSession;
use FreeCountry\Security\SessionStore;
use FreeCountry\Support\ErrorHandler;
use FreeCountry\Support\Flash;
use FreeCountry\Support\Logger;
use FreeCountry\View\Art;
use FreeCountry\View\Assets;
use FreeCountry\View\BoardText;
use FreeCountry\View\View;

/**
 * The application: builds services when first needed and turns a request into a response.
 *
 * Request flow:
 *   1. public/index.php calls App::main().
 *   2. Any POST must carry a valid CSRF token, or it stops here with a 403.
 *   3. The router finds the handler from config/routes.php.
 *   4. Every response gets the security headers, Cache-Control: no-store and any login
 *      cookies set during the request.
 *   5. Any exception becomes a logged error and a generic error page with a reference code.
 *   6. After the page is sent and the connection closed, waiting emails go out.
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
    private ?HttpClient $http;
    private ?Mailer $mailer;
    private ?Outbox $outbox = null;
    private ?Players $players = null;
    private ?Auth $auth = null;
    private ?Accounts $accounts = null;
    private ?PasswordPolicy $passwordPolicy = null;
    private ?PlayerName $playerNames = null;
    private ?Flash $flash = null;
    private ?SignUp $signUp = null;
    private ?Palette $palette = null;
    private ?PlayerStates $playerStates = null;
    private ?Catalog $catalog = null;
    private ?Dice $dice;
    private ?Patrols $patrols = null;
    private ?AidStation $aidStation = null;
    private ?Stash $stash = null;
    private ?PlayerGear $playerGear = null;
    private ?Shop $shop = null;
    private ?Stories $stories = null;
    private ?InvasionNight $invasionNight = null;
    private ?Briefings $briefings = null;
    private ?Boards $boards = null;
    private ?SecondWinds $secondWinds = null;
    private ?BossRules $bossRules = null;
    private ?BossRuns $bossRuns = null;
    private ?Net $net = null;
    private ?EventPosts $eventPosts = null;
    private ?WordFilter $slurs = null;

    /**
     * Tests pass their own session, clock, HTTP client, mailer, dice and balance numbers. The real
     * ones are built from the config and config/balance.php when first needed.
     */
    public function __construct(
        private readonly string $root,
        private readonly Config $config,
        private readonly Logger $logger,
        ?SessionStore $session = null,
        ?GameClock $clock = null,
        ?HttpClient $http = null,
        ?Mailer $mailer = null,
        ?Dice $dice = null,
        ?Balance $balance = null,
    ) {
        $this->session = $session ?? new NativeSession($config->secureCookies());
        $this->clock = $clock;
        $this->http = $http;
        $this->mailer = $mailer;
        $this->dice = $dice;
        $this->balance = $balance;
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
        $app->afterResponse();
    }

    /**
     * Once the page is out: save the session, close the connection, then send waiting emails.
     * The player never waits on the mail server, and a page that sends an email takes no
     * longer than one that doesn't.
     */
    public function afterResponse(): void
    {
        if ($this->outbox === null || $this->outbox->pending() === []) {
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }

        $this->outbox->flush();
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->dispatch($request);
        } catch (\Throwable $exception) {
            $response = $this->errorResponse(500, $this->errors->report($exception));
        }

        foreach ($this->auth?->cookies() ?? [] as $cookie) {
            $response = $response->withCookie($cookie);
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

    public function session(): SessionStore
    {
        return $this->session;
    }

    public function flash(): Flash
    {
        return $this->flash ??= new Flash($this->session);
    }

    public function signUp(): SignUp
    {
        return $this->signUp ??= new SignUp($this->session);
    }

    public function http(): HttpClient
    {
        return $this->http ??= new CurlHttpClient();
    }

    public function palette(): Palette
    {
        return $this->palette ??= Palette::fromFile($this->root . '/public/assets/css/app.css');
    }

    /**
     * Where email goes: Brevo's SMTP relay, or the log (mail.transport "log").
     */
    public function mailer(): Mailer
    {
        if ($this->mailer === null) {
            $this->mailer = $this->config->string('mail.transport') === Config::MAIL_LOG
                ? new LogMailer($this->logger)
                : new SmtpMailer(
                    $this->config->string('mail.smtp.host'),
                    $this->config->int('mail.smtp.port'),
                    $this->config->string('mail.smtp.user'),
                    $this->config->string('mail.smtp.password'),
                    $this->config->host(),
                );
        }

        return $this->mailer;
    }

    public function outbox(): Outbox
    {
        return $this->outbox ??= new Outbox($this->mailer(), $this->logger);
    }

    public function players(): Players
    {
        return $this->players ??= new Players($this->db());
    }

    public function auth(): Auth
    {
        return $this->auth ??= new Auth(
            $this->session,
            $this->csrf(),
            $this->players(),
            new RememberTokens($this->db()),
            $this->logger,
            $this->config->secureCookies(),
        );
    }

    public function accounts(): Accounts
    {
        return $this->accounts ??= new Accounts(
            $this->db(),
            $this->players(),
            new InviteCodes($this->db()),
            EmailTokens::verification($this->db()),
            EmailTokens::reset($this->db()),
            new RememberTokens($this->db()),
            new LoginThrottle($this->db()),
            new RateLimiter($this->db()),
            $this->outbox(),
            new AccountEmails($this->view(), $this->palette(), $this->config->url()),
        );
    }

    public function passwordPolicy(): PasswordPolicy
    {
        return $this->passwordPolicy ??= new PasswordPolicy(
            new CommonPasswords($this->root . '/resources/common-passwords/sha256-16.txt'),
            new PwnedPasswords($this->http()),
            $this->logger,
        );
    }

    /**
     * Each player's game day: health, patrols, supplies, gear and the 0400 reset.
     */
    public function playerStates(): PlayerStates
    {
        return $this->playerStates ??= new PlayerStates($this->db(), $this->clock(), $this->balance(), $this->catalog());
    }

    /**
     * The enemies, patrol events and gear by id, from config/enemies.php, config/events.php and
     * config/gear.php.
     */
    public function catalog(): Catalog
    {
        return $this->catalog ??= Catalog::load($this->root . '/config');
    }

    /**
     * Every random roll in the game. Unpredictable in production; tests pass their own.
     */
    public function dice(): Dice
    {
        return $this->dice ??= new RandomDice();
    }

    /**
     * Patrols, events and fights.
     */
    public function patrols(): Patrols
    {
        return $this->patrols ??= new Patrols(
            $this->db(),
            $this->playerStates(),
            $this->catalog(),
            PatrolRules::fromBalance($this->balance()),
            new Combat(CombatRules::fromBalance($this->balance()), $this->dice()),
            $this->dice(),
            $this->logger,
            $this->stories(),
            $this->boards(),
            $this->bossRules()->holdouts,
            $this->eventPosts(),
        );
    }

    /**
     * Each player's story: invasion night, the briefings had, the story events found and the
     * bosses' flags, with the story's rules.
     */
    public function stories(): Stories
    {
        return $this->stories ??= new Stories($this->db(), StoryRules::fromBalance($this->balance(), $this->catalog()->story()));
    }

    /**
     * Invasion night: its scene cards and its guided fight.
     */
    public function invasionNight(): InvasionNight
    {
        if ($this->invasionNight === null) {
            $plan = $this->catalog()->story()->night ?? throw new \LogicException('config/story.php has no invasion night.');
            $this->invasionNight = new InvasionNight(
                $this->db(),
                $this->stories(),
                $this->playerStates(),
                $this->catalog(),
                GuidedFight::from($plan, $this->stories()->rules(), $this->patrols()->combat()->rules()),
                count($this->content()->cards($plan->cards)['cards']),
                $this->logger,
            );
        }

        return $this->invasionNight;
    }

    /**
     * The bosses' numbers and signature moves, and the holdouts', from config/balance.php.
     */
    public function bossRules(): BossRules
    {
        return $this->bossRules ??= BossRules::fromBalance($this->balance(), $this->catalog()->story());
    }

    /**
     * The boss runs: Bakalar, then City Hall.
     */
    public function bossRuns(): BossRuns
    {
        return $this->bossRuns ??= new BossRuns(
            $this->db(),
            $this->playerStates(),
            $this->patrols(),
            $this->stories(),
            $this->boards(),
            $this->bossRules(),
            $this->catalog(),
            $this->patrols()->combat(),
            $this->logger,
            $this->eventPosts(),
        );
    }

    /**
     * Harlan's briefings: opening the one that is due, and its supply drop.
     */
    public function briefings(): Briefings
    {
        return $this->briefings ??= new Briefings($this->db(), $this->playerStates(), $this->patrols(), $this->stories(), $this->logger);
    }

    /**
     * The safehouse board: each player's jobs for the game day, what they pay, and the second winds
     * a full board earns.
     */
    public function boards(): Boards
    {
        return $this->boards ??= new Boards(
            $this->db(),
            $this->playerStates(),
            BoardRules::fromBalance($this->balance(), $this->catalog()->story()),
            $this->logger,
        );
    }

    /**
     * The words on the board and the second wind, from the content folder.
     */
    public function boardText(): BoardText
    {
        return new BoardText(
            $this->content(),
            $this->boards()->rules(),
            $this->catalog()->story()->secondWind ?? throw new \LogicException('config/story.php names no second wind file.'),
        );
    }

    /**
     * Using a second wind, while out until 0400 after a loss.
     */
    public function secondWinds(): SecondWinds
    {
        return $this->secondWinds ??= new SecondWinds($this->db(), $this->playerStates(), $this->patrols(), $this->boards(), $this->logger);
    }

    /**
     * The aid station: heals, paid from carried supplies, then the stash.
     */
    public function aidStation(): AidStation
    {
        return $this->aidStation ??= new AidStation($this->db(), $this->playerStates(), $this->patrols(), $this->logger);
    }

    /**
     * The stash in the safehouse.
     */
    public function stash(): Stash
    {
        return $this->stash ??= new Stash($this->db(), $this->playerStates(), $this->patrols(), $this->boards(), $this->logger);
    }

    /**
     * Every gear item with its numbers, from config/gear.php and config/balance.php.
     */
    public function armory(): Armory
    {
        return $this->playerStates()->armory();
    }

    /**
     * Gear: wearing, leaving, and a win's drop.
     */
    public function playerGear(): PlayerGear
    {
        return $this->playerGear ??= new PlayerGear($this->db(), $this->playerStates(), $this->patrols(), $this->logger);
    }

    /**
     * Dutch's shop: buying and selling gear at his prices, and the day's captured piece.
     */
    public function shop(): Shop
    {
        return $this->shop ??= new Shop(
            $this->db(),
            $this->playerStates(),
            $this->patrols(),
            ShopRules::fromBalance($this->balance(), $this->armory()->rules()),
            $this->logger,
        );
    }

    /**
     * Player name rules, with the slur filter and the reserved names from the content folder.
     */
    public function playerNames(): PlayerName
    {
        return $this->playerNames ??= new PlayerName(
            $this->slurs(),
            new WordFilter($this->content()->filter('reserved-names')),
        );
    }

    /**
     * The slur filter, from the content folder's filters/slurs.json. Names and the net use it alike.
     */
    public function slurs(): WordFilter
    {
        return $this->slurs ??= new WordFilter($this->content()->filter('slurs'));
    }

    /**
     * The radio net: posts, replies, deleting, reactions and follows, with its numbers from
     * config/balance.php and its reactions and link domains from config/net.php.
     */
    public function net(): Net
    {
        return $this->net ??= new Net(
            $this->db(),
            new Posts($this->db()),
            NetRules::fromBalance($this->balance()),
            $this->catalog()->net(),
            $this->stories(),
            $this->clock(),
            $this->slurs(),
            new LinkFilter($this->catalog()->net()->linkDomains),
            $this->logger,
        );
    }

    /**
     * The game's posts on the net for a player: a level-up or a boss win.
     */
    public function eventPosts(): EventPosts
    {
        return $this->eventPosts ??= new EventPosts($this->db(), new Posts($this->db()), $this->catalog()->net(), $this->dice(), $this->logger);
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
                // New replies under the player's posts, for the Safehouse tab (decision 78). Only a page
                // that found a logged-in player asks.
                function (): int {
                    $player = $this->auth()->known();

                    return $player === null ? 0 : $this->net()->posts()->newReplyCount($player->id);
                },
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
