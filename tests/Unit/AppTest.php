<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit;

use FreeCountry\App;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Http\Request;
use FreeCountry\Http\Response;
use FreeCountry\Security\Csrf;
use FreeCountry\Support\Logger;
use FreeCountry\Tests\Support\ArraySessionStore;
use FreeCountry\Tests\Support\TempDirectory;
use PHPUnit\Framework\TestCase;

/**
 * Whole requests through the app, without a web server or database.
 */
final class AppTest extends TestCase
{
    use TempDirectory;

    private const ROOT = __DIR__ . '/../..';

    public function testTheFrontDoorIsTheLandingPage(): void
    {
        $response = $this->app('production')->handle(new Request('GET', '/'));

        self::assertSame(200, $response->status);
        foreach ([
            'They took Columbus. Take it back.',
            'Patrol every day.',
            'Free your town.',
            'Fight with the resistance.',
            'SAMPLE INTERCEPT // 0400',
            'href="/enlist"',
            'href="/login"',
            'poster-landing.svg',
            'Copyright &copy; 2026 <a class="footer-owner" href="https://jimlunsford.com">Jim Lunsford</a>. All rights reserved.',
            'A <a class="footer-owner" href="https://phoenix233.com">Phoenix 2:33 LLC</a> Project.',
            'href="/terms"',
            'href="/privacy"',
            'href="/about"',
            'Ages 13 and up.',
            'Free. Plays in your browser.',
        ] as $expected) {
            self::assertStringContainsString($expected, $response->body);
        }
        self::assertStringNotContainsString('Style guide', $response->body);
    }

    public function testTheAboutTermsAndPrivacyPagesGiveTheSupportAddress(): void
    {
        $app = $this->app('production');

        foreach (['/about', '/privacy'] as $path) {
            $response = $app->handle(new Request('GET', $path));
            self::assertSame(200, $response->status, $path);
            self::assertStringContainsString('support@freecountrygame.com', $response->body, $path);
        }

        $about = $app->handle(new Request('GET', '/about'))->body;
        self::assertStringContainsString('href="https://jimlunsford.com">Jim Lunsford</a>', $about);

        $privacy = $app->handle(new Request('GET', '/privacy'))->body;
        foreach (['email address', 'player name', 'birth month and year', 'background', 'IP address', 'Brevo'] as $expected) {
            self::assertStringContainsString($expected, $privacy);
        }

        $terms = $app->handle(new Request('GET', '/terms'));
        self::assertSame(200, $terms->status);
        self::assertStringContainsString('invite only', $terms->body);
    }

    public function testTheStyleGuideDoesNotExistInProduction(): void
    {
        $app = $this->app('production');

        self::assertSame(404, $app->handle(new Request('GET', '/styleguide'))->status);
        self::assertSame(404, $this->post($app, '/styleguide')->status);
    }

    public function testTheStyleGuideWorksInDevelopment(): void
    {
        $response = $this->app('development')->handle(new Request('GET', '/styleguide'));

        self::assertSame(200, $response->status);
        self::assertStringContainsString('<h1>Style guide</h1>', $response->body);
        self::assertStringNotContainsString('noindex', $response->body, 'The dev site is open to search engines.');
    }

    public function testTheTestErrorButtonIsGoneWhenItIsOff(): void
    {
        $app = $this->app('development');

        self::assertStringNotContainsString('Force a test error', $app->handle(new Request('GET', '/styleguide'))->body);
        self::assertSame(404, $this->post($app, '/styleguide/error')->status);
    }

    public function testTheTestErrorButtonShowsOnlyAReferenceAndLogsTheDetails(): void
    {
        $app = $this->app('development', '', true);

        self::assertStringContainsString('Force a test error', $app->handle(new Request('GET', '/styleguide'))->body);

        $response = $this->post($app, '/styleguide/error');

        self::assertSame(500, $response->status);
        self::assertStringContainsString('Signal lost', $response->body);
        self::assertSame(1, preg_match('#Reference: <code>([0-9a-f]{8})</code>#', $response->body, $match));
        foreach (['Test error', 'RuntimeException', 'StyleGuideController', 'Stack trace', '{main}', (string) realpath(self::ROOT)] as $detail) {
            self::assertStringNotContainsString($detail, $response->body, 'Visitors never see error details.');
        }

        $log = (string) file_get_contents($app->logger()->path());
        self::assertStringContainsString('"ref":"' . $match[1] . '"', $log);
        self::assertStringContainsString('RuntimeException: Test error from the style guide button.', $log);
    }

    public function testTheTestErrorButtonStillNeedsItsToken(): void
    {
        $response = $this->app('development', '', true)->handle(new Request('POST', '/styleguide/error'));

        self::assertSame(403, $response->status);
    }

    public function testTheStyleGuideNeverReadsThePrivateContent(): void
    {
        // A content folder with none of the sample files: the style guide must not care.
        $response = $this->app('development', $this->makeTempDirectory())->handle(new Request('GET', '/styleguide'));

        self::assertSame(200, $response->status);
        self::assertStringContainsString('Sample event (checkpoint)', $response->body);
    }

    public function testAPostWithoutATokenIsRefused(): void
    {
        $response = $this->app('development')->handle(new Request('POST', '/styleguide'));

        self::assertSame(403, $response->status);
        self::assertStringContainsString('Form expired', $response->body);
    }

    public function testAPostWithAWrongTokenIsRefused(): void
    {
        $app = $this->app('development');
        $app->csrf()->token();

        $response = $app->handle(new Request('POST', '/styleguide', [], [Csrf::FIELD => str_repeat('0', 128)]));

        self::assertSame(403, $response->status);
    }

    public function testAPostWithItsTokenGoesThrough(): void
    {
        $response = $this->post($this->app('development'), '/styleguide');

        self::assertSame(303, $response->status);
        self::assertSame('/styleguide?check=passed#forms', $response->header('Location'));
    }

    public function testTheTokenCanComeInAHeader(): void
    {
        $app = $this->app('development');

        $response = $app->handle(new Request('POST', '/styleguide', [], [], [Csrf::HEADER => $app->csrf()->token()]));

        self::assertSame(303, $response->status);
    }

    public function testUnknownAddressesAreOffTheMap(): void
    {
        $response = $this->app('production')->handle(new Request('GET', '/nowhere'));

        self::assertSame(404, $response->status);
        self::assertStringContainsString('Off the map', $response->body);
    }

    public function testAWrongMethodSaysWhichAreAllowed(): void
    {
        $response = $this->post($this->app('production'), '/');

        self::assertSame(405, $response->status);
        self::assertSame('GET, HEAD', $response->header('Allow'));
    }

    public function testEveryResponseCarriesTheSecurityHeadersAndNoStore(): void
    {
        $app = $this->app('development');

        foreach ([
            $app->handle(new Request('GET', '/')),
            $app->handle(new Request('GET', '/nowhere')),
            $app->handle(new Request('POST', '/styleguide')),
            $this->post($app, '/styleguide'),
        ] as $response) {
            self::assertNotNull($response->header('Content-Security-Policy'));
            self::assertSame('nosniff', $response->header('X-Content-Type-Options'));
            self::assertSame('no-store', $response->header('Cache-Control'));
        }
    }

    public function testErrorsShowAReferenceAndLogTheDetails(): void
    {
        $emptyContent = $this->makeTempDirectory();
        $app = $this->app('production', $emptyContent);

        $response = $app->handle(new Request('GET', '/'));

        self::assertSame(500, $response->status);
        self::assertStringContainsString('Signal lost', $response->body);
        self::assertSame(1, preg_match('#Reference: <code>([0-9a-f]{8})</code>#', $response->body, $match));
        self::assertStringNotContainsString('content.json', $response->body, 'Players never see error details.');
        self::assertStringNotContainsString($emptyContent, $response->body);

        $log = (string) file_get_contents($app->logger()->path());
        self::assertStringContainsString('"ref":"' . $match[1] . '"', $log);
        self::assertStringContainsString('content.json', $log);
    }

    private function app(string $environment, string $contentPath = '', bool $testErrorButton = false): App
    {
        $dir = $this->makeTempDirectory();
        $root = (string) realpath(self::ROOT);
        $config = (new ConfigLoader($root))->fromArray([
            'app' => ['env' => $environment, 'url' => 'https://dev.example.test', 'test_error_button' => $testErrorButton],
            'db' => ['host' => '127.0.0.1', 'port' => 3306, 'name' => 'unused', 'user' => 'unused', 'password' => ''],
            'session' => ['secure' => true],
            'log' => ['path' => $dir . '/logs/freecountry.log'],
            'mail' => ['transport' => 'smtp', 'smtp' => ['host' => 'smtp.example.test', 'port' => 465, 'user' => 'unused', 'password' => 'unused']],
            'content' => ['path' => $contentPath],
        ]);

        return new App($root, $config, new Logger($config->string('log.path')), new ArraySessionStore());
    }

    private function post(App $app, string $path): Response
    {
        return $app->handle(new Request('POST', $path, [], [Csrf::FIELD => $app->csrf()->token()]));
    }
}
