<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Account;

use FreeCountry\Account\CommonPasswords;
use FreeCountry\Account\PasswordPolicy;
use FreeCountry\Account\PwnedPasswords;
use FreeCountry\Support\Logger;
use FreeCountry\Tests\Support\FakeHttpClient;
use FreeCountry\Tests\Support\TempDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PasswordPolicyTest extends TestCase
{
    use TempDirectory;

    private const LIST = __DIR__ . '/../../../resources/common-passwords/sha256-16.txt';

    private Logger $logger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logger = new Logger($this->makeTempDirectory() . '/test.log');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function goodPasswords(): iterable
    {
        yield 'twelve characters' => ['trombone lad'];
        yield 'a passphrase with spaces' => ['trombone ladder sunrise'];
        yield 'any characters at all' => ['ñandú 🦤 kiwi ☂ 42'];
        yield 'only spaces and symbols count too' => ['  !!  ??  ##  '];
        yield 'the longest allowed' => [str_repeat('trombone ', 28) . 'abcd'];
    }

    #[DataProvider('goodPasswords')]
    public function testAcceptsLongPasswordsWithNoCompositionRules(string $password): void
    {
        self::assertNull($this->policy(FakeHttpClient::clean())->problem($password));
    }

    public function testRefusesFewerThanTwelveCharacters(): void
    {
        $policy = $this->policy(FakeHttpClient::clean());

        self::assertStringContainsString('at least 12 characters', (string) $policy->problem('trombone la'));
        // Characters, not bytes: eleven accented letters are still eleven.
        self::assertStringContainsString('at least 12 characters', (string) $policy->problem(str_repeat('é', 11)));
        self::assertNull($policy->problem(str_repeat('é', 6) . ' tromb'));
    }

    public function testRefusesPasswordsLongerThanTheLimit(): void
    {
        self::assertStringContainsString('256 characters or fewer', (string) $this->policy(FakeHttpClient::clean())->problem(str_repeat('a b', 86)));
    }

    public function testRefusesTheEmailAddressAsThePassword(): void
    {
        $problem = $this->policy(FakeHttpClient::clean())->problem('Player.One@Example.com', 'player.one@example.com');

        self::assertSame('Your password can\'t be your email address.', $problem);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function commonPasswords(): iterable
    {
        yield 'on the list' => ['password1234'];
        yield 'capitals do not hide it' => ['PassWord1234'];
        yield 'a listed word with digits and symbols added' => ['dragon2024!!!'];
        yield 'one short piece repeated' => ['abcabcabcabc'];
        yield 'one letter over and over' => ['aaaaaaaaaaaa'];
        yield 'a listed word twice' => ['passwordpassword'];
    }

    #[DataProvider('commonPasswords')]
    public function testRefusesCommonPasswordsFromTheLocalList(string $password): void
    {
        $http = FakeHttpClient::clean();

        self::assertStringContainsString('too common', (string) $this->policy($http)->problem($password));
        self::assertSame([], $http->requests, 'A password the local list catches never leaves the server.');
    }

    public function testRefusesAPasswordFoundInABreach(): void
    {
        $password = 'trombone ladder sunrise';
        $hash = strtoupper(sha1($password));
        $http = new FakeHttpClient("0018A45C4D1DEF81644B54AB7F969B88D65:3\r\n" . substr($hash, 5) . ":42\r\n");

        self::assertStringContainsString('data breach', (string) $this->policy($http)->problem($password));
    }

    public function testSendsOnlyTheFirstFiveHashCharactersWithPadding(): void
    {
        $password = 'trombone ladder sunrise';
        $http = FakeHttpClient::clean();

        $this->policy($http)->problem($password);

        self::assertCount(1, $http->requests);
        $hash = strtoupper(sha1($password));
        self::assertSame('https://api.pwnedpasswords.com/range/' . substr($hash, 0, 5), $http->requests[0]['url']);
        self::assertStringNotContainsString($password, implode("\n", $http->requests[0]['headers']));
        self::assertStringNotContainsString(substr($hash, 5), $http->requests[0]['url']);
        self::assertContains('Add-Padding: true', $http->requests[0]['headers']);
    }

    public function testPaddingLinesAreNotBreaches(): void
    {
        $password = 'trombone ladder sunrise';
        $suffix = substr(strtoupper(sha1($password)), 5);

        self::assertNull($this->policy(new FakeHttpClient($suffix . ":0\r\n"))->problem($password));
    }

    public function testFallsBackToTheLocalListAndLogsWhenTheServiceIsDown(): void
    {
        $policy = $this->policy(new FakeHttpClient('', 200, true));

        self::assertNull($policy->problem('trombone ladder sunrise'), 'An outage must not stop sign-up.');
        self::assertStringContainsString('too common', (string) $policy->problem('password1234'), 'The local list still works.');

        $log = (string) file_get_contents($this->logger->path());
        self::assertStringContainsString('Pwned Passwords could not be reached. Checked the local list only.', $log);
        self::assertStringNotContainsString('trombone', $log, 'The password never reaches the log.');
    }

    public function testAnErrorAnswerAlsoFallsBack(): void
    {
        self::assertNull($this->policy(new FakeHttpClient('Service unavailable', 503))->problem('trombone ladder sunrise'));
        self::assertStringContainsString('503', (string) file_get_contents($this->logger->path()));
    }

    public function testHashesWithArgon2id(): void
    {
        $hash = PasswordPolicy::hash('trombone ladder sunrise');

        self::assertStringStartsWith('$argon2id$', $hash);
        self::assertTrue(password_verify('trombone ladder sunrise', $hash));
        self::assertFalse(PasswordPolicy::needsRehash($hash));
        self::assertTrue(PasswordPolicy::needsRehash(password_hash('x', PASSWORD_BCRYPT)));
    }

    private function policy(FakeHttpClient $http): PasswordPolicy
    {
        return new PasswordPolicy(new CommonPasswords(self::LIST), new PwnedPasswords($http), $this->logger);
    }
}
