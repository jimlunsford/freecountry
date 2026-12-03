<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Account;

use FreeCountry\Account\LoginThrottle;
use FreeCountry\Account\Rules;
use FreeCountry\Support\Network;
use PHPUnit\Framework\TestCase;

final class LoginThrottleTest extends TestCase
{
    private const NOW = 1_800_000_000;

    public function testDelaysDoubleAfterTheFreeFailuresAndStopAtFifteenMinutes(): void
    {
        $free = Rules::LOGIN_PAIR_FREE_FAILURES;

        self::assertSame(0, LoginThrottle::delay($free - 1, $free));
        self::assertSame(1, LoginThrottle::delay($free, $free));
        self::assertSame(2, LoginThrottle::delay($free + 1, $free));
        self::assertSame(4, LoginThrottle::delay($free + 2, $free));
        self::assertSame(512, LoginThrottle::delay($free + 9, $free));
        self::assertSame(900, LoginThrottle::delay($free + 10, $free));
        self::assertSame(900, LoginThrottle::delay($free + 500, $free), 'Never a hard lockout, only the longest delay.');
    }

    public function testFiveFailuresForOneAccountAreFree(): void
    {
        $attempts = $this->failures('a', 4, self::NOW - 10);

        self::assertSame(0, LoginThrottle::evaluate($attempts, 'a', self::NOW));
    }

    public function testThenEachTryWaitsLongerThanTheLast(): void
    {
        $five = $this->failures('a', 5, self::NOW);
        $seven = $this->failures('a', 7, self::NOW);

        self::assertSame(1, LoginThrottle::evaluate($five, 'a', self::NOW));
        self::assertSame(4, LoginThrottle::evaluate($seven, 'a', self::NOW));
        self::assertSame(0, LoginThrottle::evaluate($seven, 'a', self::NOW + 4), 'The wait runs out on its own.');
    }

    public function testOtherAccountsFromTheSameNetworkAreNotSlowedByOneAccount(): void
    {
        self::assertSame(0, LoginThrottle::evaluate($this->failures('a', 8, self::NOW), 'b', self::NOW));
    }

    public function testManyAccountsFromOneNetworkSlowTheWholeNetwork(): void
    {
        $attempts = [];
        for ($i = 0; $i < Rules::LOGIN_NETWORK_FREE_FAILURES; $i++) {
            $attempts[] = ['email' => 'account-' . $i, 'success' => false, 'time' => self::NOW];
        }

        self::assertSame(1, LoginThrottle::evaluate($attempts, 'someone-new', self::NOW));
    }

    public function testASuccessClearsThatAccountsFailures(): void
    {
        $attempts = $this->failures('a', 7, self::NOW - 1);
        $attempts[] = ['email' => 'a', 'success' => true, 'time' => self::NOW];

        self::assertSame(0, LoginThrottle::evaluate($attempts, 'a', self::NOW));
    }

    public function testFailuresOlderThanAnHourAreForgotten(): void
    {
        $attempts = $this->failures('a', 9, self::NOW - Rules::LOGIN_WINDOW_SECONDS);

        self::assertSame(0, LoginThrottle::evaluate($attempts, 'a', self::NOW));
    }

    public function testEmailsAndNetworksAreHashedAndIPv6CountsByItsSlash64(): void
    {
        self::assertSame(LoginThrottle::emailHash('Player@Example.com'), LoginThrottle::emailHash(' player@example.com '));
        self::assertSame(64, strlen(LoginThrottle::emailHash('player@example.com')));
        self::assertStringNotContainsString('player', LoginThrottle::emailHash('player@example.com'));

        self::assertSame('2001:db8:1:2::/64', Network::key('2001:db8:1:2:aaaa:bbbb:cccc:dddd'));
        self::assertSame(LoginThrottle::networkHash('2001:db8:1:2::1'), LoginThrottle::networkHash('2001:db8:1:2::ffff'));
        self::assertNotSame(LoginThrottle::networkHash('2001:db8:1:2::1'), LoginThrottle::networkHash('2001:db8:1:3::1'));
        self::assertSame('203.0.113.9', Network::key('::ffff:203.0.113.9'));
        self::assertSame('203.0.113.9', Network::key('203.0.113.9'));
    }

    /**
     * @return list<array{email: string, success: bool, time: int}>
     */
    private function failures(string $email, int $count, int $last): array
    {
        $attempts = [];
        for ($i = $count - 1; $i >= 0; $i--) {
            $attempts[] = ['email' => $email, 'success' => false, 'time' => $last - $i];
        }

        return $attempts;
    }
}
