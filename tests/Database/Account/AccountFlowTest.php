<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Database\Account;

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
        foreach (['Mechanic', 'Nurse', 'Hunter', 'Cop', 'Veteran', 'Farmer', 'Firefighter', 'Finds more supplies on patrol.', 'You can\'t change it later.'] as $expected) {
            self::assertStringContainsString($expected, $backgrounds->body);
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

        $town = $browser->get('/town');
        self::assertSame(200, $town->status);
        foreach (['Ash', 'Background: Hunter', 'Finds more supplies on patrol.', 'next phase', 'Log out', 'class="tabbar"'] as $expected) {
            self::assertStringContainsString($expected, $town->body);
        }
        self::assertSame(302, $browser->get('/')->status, 'A logged-in player goes straight to town.');

        $this->assertRedirect('/login', $browser->post('/logout'));
        self::assertArrayNotHasKey(self::REMEMBER, $browser->cookies);
        self::assertStringContainsString('You&#039;re logged out.', $browser->get('/login')->body);
        $this->assertRedirect('/login', $browser->get('/town'));
        self::assertSame(0, $this->rows('remember_tokens'));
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
