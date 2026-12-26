<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Account;

use FreeCountry\Account\Accounts;
use FreeCountry\Account\Background;
use FreeCountry\Account\InviteCodes;
use FreeCountry\Account\PasswordPolicy;
use FreeCountry\Account\Rules;
use FreeCountry\App;
use FreeCountry\Config\ConfigLoader;
use FreeCountry\Http\Response;
use FreeCountry\Tests\Support\AccountTestCase;
use FreeCountry\Tests\Support\ArraySessionStore;
use FreeCountry\Tests\Support\Browser;
use FreeCountry\Tests\Support\FakeHttpClient;

/**
 * Whole journeys through the real routes, controllers and templates: sign-up, confirming the
 * email, logging in and out, staying logged in and resetting the password.
 */
final class AccountFlowTest extends AccountTestCase
{
    private const REMEMBER = '__Host-fc_remember';

    public function testSignUpConfirmLogInAndLogOut(): void
    {
        $browser = $this->browser();
        $code = $this->invite();

        $page = $browser->get('/enlist');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('invite-only while we build it', $page->body);
        self::assertStringContainsString('step 1 of 5', $page->body);

        $wrong = $browser->post('/enlist', ['step' => 'invite', 'code' => 'AAAA-BBBB-CCCC']);
        self::assertSame(422, $wrong->status);
        self::assertStringContainsString('That code doesn&#039;t exist.', $wrong->body);

        $this->assertRedirect('/enlist', $browser->post('/enlist', ['step' => 'invite', 'code' => strtolower($code)]));
        self::assertStringContainsString('Email and password', $browser->get('/enlist')->body);

        $bad = $browser->post('/enlist', ['step' => 'account', 'email' => 'ash@', 'password' => 'short pass']);
        self::assertSame(422, $bad->status);
        self::assertStringContainsString('does not look like an email', $bad->body);
        self::assertStringContainsString('at least 12 characters', $bad->body);
        self::assertStringNotContainsString('short pass', $bad->body, 'A password is never sent back.');

        $this->assertRedirect('/enlist', $browser->post('/enlist', ['step' => 'account', 'email' => 'Ash@Example.com', 'password' => self::PASSWORD]));
        self::assertStringNotContainsString(self::PASSWORD, serialize($browser->session->data), 'The session holds a hash, not the password.');

        // content-sample's reserved list holds the placeholder "samplereserved".
        $reserved = $browser->post('/enlist', ['step' => 'name', 'name' => 'SampleReserved']);
        self::assertSame(422, $reserved->status);
        self::assertStringContainsString('That name is reserved.', $reserved->body);
        $this->assertRedirect('/enlist', $browser->post('/enlist', ['step' => 'name', 'name' => '  Ash  ']));

        $agePage = $browser->get('/enlist');
        self::assertStringContainsString('When were you born?', $agePage->body);
        self::assertDoesNotMatchRegularExpression('/\b13\b/', strip_tags($agePage->body), 'The question does not say what age is needed.');
        $this->assertRedirect('/enlist', $browser->post('/enlist', ['step' => 'age', 'month' => '4', 'year' => '2001']));

        $backgrounds = $browser->get('/enlist');
        foreach (['Mechanic', 'Nurse', 'Hunter', 'Cop', 'Veteran', 'Farmer', 'Firefighter', 'You can\'t change it later.'] as $expected) {
            self::assertStringContainsString($expected, $backgrounds->body);
        }
        foreach (['mechanic', 'nurse', 'hunter', 'cop', 'veteran', 'farmer', 'firefighter'] as $background) {
            self::assertStringContainsString('<span class="choice__line">Placeholder ' . $background . ' card.</span>', $backgrounds->body, 'Each background shows its card from the content.');
            self::assertStringContainsString('<span class="choice__bonus">Placeholder ' . $background . ' bonus.</span>', $backgrounds->body, 'And its bonus in plain words.');
        }

        self::assertSame(0, $this->rows('players'), 'Nothing is stored until the last step.');
        $this->assertRedirect('/check-email', $browser->post('/enlist', ['step' => 'background', 'background' => 'hunter']));
        self::assertSame(1, $this->rows('players'));

        $check = $browser->get('/check-email');
        self::assertStringContainsString('Ash@Example.com', $check->body);
        self::assertStringContainsString('Send it again', $check->body);

        // Logging in before confirming leads back to the email page.
        $this->assertRedirect('/check-email', $browser->post('/login', ['email' => 'ash@example.com', 'password' => self::PASSWORD]));
        self::assertStringContainsString('Confirm your email first', $browser->get('/check-email')->body);

        $token = $this->tokenFromEmail('/verify');
        $landing = $browser->get('/verify?token=' . $token);
        $this->assertRedirect('/verify', $landing);
        self::assertStringContainsString('Confirm my email', $browser->get('/verify')->body);
        self::assertSame(1, $this->rows('verification_tokens'), 'Opening the link uses nothing up. Only the button does.');

        $this->assertRedirect('/login', $browser->post('/verify'));
        self::assertTrue((bool) $this->players()->findByEmail('ash@example.com')?->emailVerified);

        $login = $browser->get('/login');
        self::assertStringContainsString('Your email is confirmed.', $login->body);
        self::assertStringContainsString('value="Ash@Example.com"', $login->body);

        $this->assertRedirect('/town', $browser->post('/login', ['email' => 'ash@example.com', 'password' => self::PASSWORD, 'remember' => '1']));
        self::assertArrayHasKey(self::REMEMBER, $browser->cookies);

        // The first visit opens invasion night, before the town (decision 55). InvasionNightFlowTest
        // plays it through. Here it is marked done.
        $this->assertRedirect('/invasion-night', $browser->get('/town'));
        self::assertStringContainsString('<title>Invasion night | Free Country</title>', $browser->get('/invasion-night')->body);
        $this->stories()->setStep($this->players()->findByEmail('ash@example.com')->id ?? 0, 0, 0, $this->now);

        $town = $browser->get('/town');
        self::assertSame(200, $town->status);
        foreach (['Ash<span class="sr-only">,</span> <span class="you__background">Hunter</span>', 'Health', 'Standing orders', 'Loudspeaker', 'New day at 0400 EST', 'Log out', 'class="tabbar"'] as $expected) {
            self::assertStringContainsString($expected, $town->body);
        }
        self::assertStringNotContainsString('/dev/tools', $town->body, 'Only admins see the dev tools.');
        self::assertSame(302, $browser->get('/')->status, 'A logged-in player goes straight to town.');

        $this->assertRedirect('/login', $browser->post('/logout'));
        self::assertArrayNotHasKey(self::REMEMBER, $browser->cookies);
        self::assertStringContainsString('You&#039;re logged out.', $browser->get('/login')->body);
        $this->assertRedirect('/login', $browser->get('/town'));
        self::assertSame(0, $this->rows('remember_tokens'));
    }

    /**
     * Decision 99: every page before login shows the town. The browser holds each one to the rules for
     * every page, the front page and the page for a lost address too.
     */
    public function testEveryPageBeforeLoginShowsTheTown(): void
    {
        $browser = $this->browser();
        foreach ([
            '/' => 'Free Country',
            '/enlist' => 'Invite code',
            '/login' => 'Log in',
            '/forgot' => 'Reset your password',
            '/about' => 'About',
            '/terms' => 'Terms',
            '/privacy' => 'Privacy',
        ] as $path => $name) {
            $page = $browser->get($path);
            self::assertSame(200, $page->status, $path);
            self::assertStringContainsString('poster-landing.svg', $page->body, $path);
            self::assertMatchesRegularExpression('#<h1 [^>]*>' . $name . '</h1>#', $page->body, $path);
        }

        $lost = $browser->get('/nowhere');
        self::assertSame(404, $lost->status);
        self::assertMatchesRegularExpression('#<h1 [^>]*>Off the map</h1>#', $lost->body);
        self::assertStringContainsString('<a class="btn scr__lead btn--primary" href="/">', $lost->body);
    }

    public function testUnder13StopsSignUpAndStoresNothing(): void
    {
        $browser = $this->browser();
        $this->walkToTheAgeStep($browser, 'kid@example.com', 'Kiddo');
        $today = $this->clock->now();

        $stop = $browser->post('/enlist', [
            'step' => 'age',
            'month' => $today->format('n'),
            'year' => (string) ((int) $today->format('Y') - 13),
        ]);

        $this->assertRedirect('/enlist/stop', $stop);
        $page = $browser->get('/enlist/stop');
        self::assertStringContainsString('You need to be 13 or older to play Free Country.', $page->body);
        self::assertStringContainsString('We didn\'t keep anything you typed.', $page->body);

        self::assertSame(0, $this->rows('players'));
        self::assertSame(['unused'], array_column((new \FreeCountry\Account\InviteCodes($this->db))->all($this->now), 'status'));
        self::assertArrayNotHasKey('signup', $browser->session->data, 'The answers are gone from the session too.');
        self::assertStringNotContainsString('kid@example.com', serialize($browser->session->data));
        self::assertSame([], $this->sentEmails());

        // The same browser can't simply go back and try another year.
        self::assertStringContainsString('13 or older', $browser->get('/enlist')->body);
        self::assertStringContainsString('13 or older', $browser->post('/enlist', ['step' => 'invite', 'code' => $this->invite()])->body);
        self::assertStringContainsString('13 or older', $browser->reopened()->get('/enlist')->body, 'Even with a fresh session.');
        self::assertSame(0, $this->rows('players'));
    }

    public function testATakenEmailGetsTheSameCheckYourEmailPage(): void
    {
        $this->makePlayer('ash@example.com', name: 'Ash');

        $taken = $this->browser();
        $this->walkToTheAgeStep($taken, 'ASH@example.com', 'Somebody');
        $taken->post('/enlist', ['step' => 'age', 'month' => '4', 'year' => '2001']);
        $takenFinish = $taken->post('/enlist', ['step' => 'background', 'background' => 'cop']);

        $fresh = $this->browser();
        $this->walkToTheAgeStep($fresh, 'new@example.com', 'Newcomer');
        $fresh->post('/enlist', ['step' => 'age', 'month' => '4', 'year' => '2001']);
        $freshFinish = $fresh->post('/enlist', ['step' => 'background', 'background' => 'cop']);

        self::assertSame($freshFinish->status, $takenFinish->status);
        self::assertSame($freshFinish->header('Location'), $takenFinish->header('Location'));
        self::assertSame(
            $this->normalize($fresh->get('/check-email')->body, 'new@example.com'),
            $this->normalize($taken->get('/check-email')->body, 'ASH@example.com'),
        );

        $subjects = array_column($this->sentEmails(), 'subject', 'to');
        self::assertSame('You already have a Free Country account', $subjects['ash@example.com']);
        self::assertSame('Confirm your email for Free Country', $subjects['new@example.com']);
    }

    public function testAConfirmLinkUsedByAMailScannerSaysAlreadyConfirmedAndLogsNobodyIn(): void
    {
        $this->registerUnconfirmed('ash@example.com', 'Ash');
        $token = $this->tokenFromEmail('/verify');

        // The player opens the link in one tab and leaves the page there.
        $tab = $this->browser();
        $this->assertRedirect('/verify', $tab->get('/verify?token=' . $token));
        self::assertStringContainsString('Confirm my email', $tab->get('/verify')->body);

        // A mail scanner opens the link and presses the button first.
        $scanner = $this->browser();
        $scanner->get('/verify?token=' . $token);
        $this->assertRedirect('/login', $scanner->post('/verify'));
        self::assertTrue((bool) $this->players()->findByEmail('ash@example.com')?->emailVerified);

        // Pressing the button in the old tab: already confirmed, not "Link expired".
        $pressed = $tab->post('/verify');
        self::assertSame(200, $pressed->status);
        $this->assertAlreadyConfirmed($pressed->body);
        $this->assertRedirect('/login', $tab->get('/town'), 'Pressing a used link logs nobody in.');

        // Opening the link again in a new browser: the same.
        $later = $this->browser();
        $this->assertRedirect('/verify', $later->get('/verify?token=' . $token));
        $opened = $later->get('/verify');
        self::assertSame(200, $opened->status);
        $this->assertAlreadyConfirmed($opened->body);
        $again = $later->post('/verify');
        self::assertSame(200, $again->status, 'Pressing again changes nothing.');
        $this->assertAlreadyConfirmed($again->body);
        $this->assertRedirect('/login', $later->get('/town'), 'Opening a used link logs nobody in.');
        self::assertArrayNotHasKey(self::REMEMBER, $later->cookies);

        // Once the link would have expired, it says so.
        $this->advance(Rules::VERIFY_LIFETIME_SECONDS);
        $expired = $this->browser();
        $expired->get('/verify?token=' . $token);
        self::assertStringContainsString('Link expired', $expired->get('/verify')->body);
    }

    public function testALinkThatNeverExistedOrExpiredSaysExpired(): void
    {
        $made = $this->browser();
        $this->assertRedirect('/verify', $made->get('/verify?token=' . str_repeat('ab', 32)));
        $opened = $made->get('/verify');
        self::assertSame(200, $opened->status);
        self::assertStringContainsString('Link expired', $opened->body);
        self::assertStringNotContainsString('already confirmed', $opened->body);
        self::assertStringNotContainsString('Confirm my email', $opened->body);

        $pressed = $made->post('/verify');
        self::assertSame(410, $pressed->status);
        self::assertStringContainsString('Link expired', $pressed->body);

        $nothing = $this->browser();
        self::assertStringContainsString('Link expired', $nothing->get('/verify')->body, 'No link at all.');
        self::assertSame(410, $nothing->post('/verify')->status);

        $this->registerUnconfirmed('ash@example.com', 'Ash');
        $token = $this->tokenFromEmail('/verify');
        $this->advance(Rules::VERIFY_LIFETIME_SECONDS);
        $late = $this->browser();
        $late->get('/verify?token=' . $token);
        self::assertStringContainsString('Link expired', $late->get('/verify')->body);
        $tooLate = $late->post('/verify');
        self::assertSame(410, $tooLate->status);
        self::assertStringContainsString('Link expired', $tooLate->body);
        self::assertFalse((bool) $this->players()->findByEmail('ash@example.com')?->emailVerified);
    }

    public function testRememberMeLogsBackInAfterTheBrowserCloses(): void
    {
        $this->makePlayer('ash@example.com');
        $browser = $this->browser();
        $browser->post('/login', ['email' => 'ash@example.com', 'password' => self::PASSWORD, 'remember' => '1']);
        $first = $browser->cookies[self::REMEMBER] ?? '';

        $later = $browser->reopened();
        self::assertSame(200, $later->get('/town')->status);
        self::assertNotSame($first, $later->cookies[self::REMEMBER] ?? '', 'The token was replaced.');

        $forgetful = $this->browser();
        $forgetful->post('/login', ['email' => 'ash@example.com', 'password' => self::PASSWORD]);
        self::assertArrayNotHasKey(self::REMEMBER, $forgetful->cookies);
        $this->assertRedirect('/login', $forgetful->reopened()->get('/town'));
    }

    public function testTooManyWrongPasswordsMeanAWait(): void
    {
        $this->makePlayer('ash@example.com');
        $browser = $this->browser();

        for ($i = 0; $i < 5; $i++) {
            $wrong = $browser->post('/login', ['email' => 'ash@example.com', 'password' => 'not the password']);
            self::assertSame(422, $wrong->status);
            self::assertStringContainsString('That email and password don&#039;t match.', $wrong->body);
        }

        $wait = $browser->post('/login', ['email' => 'ash@example.com', 'password' => self::PASSWORD]);
        self::assertSame(429, $wait->status);
        self::assertStringContainsString('Too many tries. Wait 1 second', $wait->body);

        $this->advance(1);
        $this->assertRedirect('/town', $browser->post('/login', ['email' => 'ash@example.com', 'password' => self::PASSWORD]));
    }

    public function testResetThePasswordFromTheEmailLink(): void
    {
        $this->makePlayer('ash@example.com');
        $phone = $this->browser();
        $phone->post('/login', ['email' => 'ash@example.com', 'password' => self::PASSWORD, 'remember' => '1']);
        self::assertSame(200, $phone->get('/town')->status);

        $browser = $this->browser();
        $unknown = $browser->post('/forgot', ['email' => 'nobody@example.com']);
        $known = $browser->post('/forgot', ['email' => 'ash@example.com']);
        self::assertSame(200, $known->status);
        self::assertSame(
            str_replace('nobody@example.com', 'X', $unknown->body),
            str_replace('ash@example.com', 'X', $known->body),
            'The answer reads the same either way.',
        );

        $token = $this->tokenFromEmail('/reset');
        $this->assertRedirect('/reset', $browser->get('/reset?token=' . $token));
        self::assertStringContainsString('Pick a new password', $browser->get('/reset')->body);

        $short = $browser->post('/reset', ['password' => 'too short']);
        self::assertSame(422, $short->status);
        self::assertStringContainsString('at least 12 characters', $short->body);

        $this->assertRedirect('/login', $browser->post('/reset', ['password' => 'a brand new passphrase']));
        self::assertStringContainsString('Password changed.', $browser->get('/login')->body);

        $this->assertRedirect('/login', $phone->get('/town'), 'The phone was logged out.');
        $this->assertRedirect('/login', $phone->reopened()->get('/town'), 'Its remember-me token is gone too.');

        self::assertSame(422, $browser->post('/login', ['email' => 'ash@example.com', 'password' => self::PASSWORD])->status);
        $this->assertRedirect('/town', $browser->post('/login', ['email' => 'ash@example.com', 'password' => 'a brand new passphrase']));

        $emails = $this->sentEmails();
        self::assertSame('Your Free Country password was changed', $emails[count($emails) - 1]['subject']);

        $again = $this->browser();
        $again->get('/reset?token=' . $token);
        self::assertStringContainsString('Link expired', $again->get('/reset')->body, 'A reset link works once.');
    }

    public function testTheShowPasswordButtonIsInThePageButHiddenUntilScriptRuns(): void
    {
        $browser = $this->browser();
        $page = $browser->get('/login');

        self::assertStringContainsString('data-reveal="login-password"', $page->body);
        self::assertMatchesRegularExpression('/<button class="reveal__button"[^>]* hidden>Show<\/button>/', $page->body);
        self::assertStringNotContainsString('onpaste', $page->body, 'Pasting a password is always allowed.');
    }

    private function walkToTheAgeStep(Browser $browser, string $email, string $name): void
    {
        $this->assertRedirect('/enlist', $browser->post('/enlist', ['step' => 'invite', 'code' => $this->invite()]));
        $this->assertRedirect('/enlist', $browser->post('/enlist', ['step' => 'account', 'email' => $email, 'password' => self::PASSWORD]));
        $this->assertRedirect('/enlist', $browser->post('/enlist', ['step' => 'name', 'name' => $name]));
    }

    private function assertAlreadyConfirmed(string $body): void
    {
        self::assertStringContainsString('Already confirmed', $body);
        self::assertStringContainsString('Your email is already confirmed. Log in.', $body);
        self::assertStringContainsString('href="/login"', $body);
        self::assertStringNotContainsString('Link expired', $body);
        self::assertStringNotContainsString('Confirm my email', $body);
    }

    /**
     * An account made through sign-up's last step, with its confirmation email sent.
     */
    private function registerUnconfirmed(string $email, string $name): void
    {
        $id = $this->db->fetchValue('SELECT id FROM invite_codes WHERE code_hash = ?', [InviteCodes::hash($this->invite())]);
        self::assertIsInt($id);
        $result = $this->accounts()->register($id, $email, PasswordPolicy::hash(self::PASSWORD), $name, 4, 2001, Background::Nurse, $this->now);
        self::assertSame(Accounts::REGISTERED, $result);
    }

    private function assertRedirect(string $location, Response $response, string $message = ''): void
    {
        self::assertContains($response->status, [302, 303], $message . ' Status ' . $response->status . ': ' . substr(strip_tags($response->body), 0, 300));
        self::assertSame($location, $response->header('Location'), $message);
    }

    private function normalize(string $html, string $email): string
    {
        return (string) preg_replace('/value="[0-9a-f]{128}"/', 'value="TOKEN"', str_replace($email, 'EMAIL', $html));
    }

    private function browser(): Browser
    {
        $settings = self::settings();
        $root = (string) realpath(self::ROOT);
        $config = (new ConfigLoader($root))->fromArray([
            'app' => ['env' => 'development', 'url' => 'https://dev.example.test', 'test_error_button' => false],
            'db' => $settings,
            'session' => ['secure' => true],
            'log' => ['path' => $this->logger->path()],
            'mail' => ['transport' => 'log', 'smtp' => ['host' => '', 'port' => 465, 'user' => '', 'password' => '']],
            'content' => ['path' => ''],
        ]);

        return new Browser(fn (ArraySessionStore $session): App => new App(
            $root,
            $config,
            $this->logger,
            $session,
            $this->clock,
            FakeHttpClient::clean(),
        ));
    }
}
