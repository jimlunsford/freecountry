<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Story;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\SignatureMove;
use FreeCountry\Game\Story\BossRules;
use FreeCountry\Game\Story\StoryBook;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

/**
 * The boss runs' numbers from config/balance.php (decisions 50, 62 and 63): each boss by its id in
 * config/story.php, each signature move, and the holdouts' shares.
 */
final class BossRulesTest extends TestCase
{
    private const CONFIG = __DIR__ . '/../../../../config';

    public function testEachRunGetsItsBossNumbersAndItsSignatureMoveFromTheBalanceFile(): void
    {
        $balance = Balance::load(self::CONFIG . '/balance.php');
        $book = self::book();
        $rules = BossRules::fromBalance($balance, $book);

        self::assertSame(['bakalar', 'city-hall'], array_keys($book->runs));
        foreach ($book->runs as $run) {
            $at = 'bosses.' . $run->boss . '.';
            $stats = $rules->boss($run);
            self::assertSame(
                [$balance->int($at . 'health'), $balance->int($at . 'attack'), $balance->int($at . 'defense'), $balance->int($at . 'win_xp'), $balance->int($at . 'win_supplies')],
                [$stats->health, $stats->attack, $stats->defense, $stats->xp, $stats->supplies],
                $run->id,
            );
            self::assertSame($run->signature, $rules->signature($run)->move);
        }

        self::assertSame(SignatureMove::WarnedStrike, $book->runs['bakalar']->signature);
        self::assertSame(SignatureMove::ExtraGuard, $book->runs['city-hall']->signature);
        $strike = $rules->signature($book->runs['bakalar']);
        self::assertSame(
            [$balance->int('signatures.warned-strike.warn_percent'), $balance->int('signatures.warned-strike.strike_percent'), $balance->int('signatures.warned-strike.cover_block_percent')],
            [$strike->warnPercent, $strike->strikePercent, $strike->coverBlockPercent],
        );
        $guard = $rules->signature($book->runs['city-hall']);
        self::assertSame(
            [$balance->int('signatures.extra-guard.below_percent'), $balance->int('signatures.extra-guard.guard_damage'), $balance->int('signatures.extra-guard.guard_rounds')],
            [$guard->belowPercent, $guard->guardDamage, $guard->guardRounds],
        );
        self::assertSame(
            [$balance->int('holdouts.fight_percent'), $balance->int('holdouts.pay_percent')],
            [$rules->holdouts->fightPercent, $rules->holdouts->payPercent],
        );
    }

    public function testBossNumbersThatDontWorkAreRefused(): void
    {
        $rules = BossRules::fromBalance(new Balance(self::data()), self::book());
        self::assertSame([90, 67], [$rules->boss(self::book()->runs['bakalar'])->health, $rules->holdouts->fightPercent], 'The numbers below work.');

        $cases = [];
        $data = self::data();
        $data['bosses']['bakalar-boss']['health'] = 0;
        $cases['bosses.bakalar-boss.health is 0. It must be 1 to 100000.'] = $data;
        $data = self::data();
        $data['bosses']['city-hall-boss']['win_supplies'] = -1;
        $cases['bosses.city-hall-boss.win_supplies is -1. It must be 0 to 100000.'] = $data;
        $data = self::data();
        $data['signatures']['warned-strike']['warn_percent'] = 0;
        $cases['signatures.warned-strike.warn_percent is 0. It must be 1 to 100.'] = $data;
        $data = self::data();
        $data['signatures']['extra-guard']['below_percent'] = 100;
        $cases['signatures.extra-guard.below_percent is 100. It must be 1 to 99.'] = $data;
        $data = self::data();
        $data['holdouts']['pay_percent'] = 101;
        $cases['holdouts.pay_percent is 101. It must be 0 to 100.'] = $data;
        $data = self::data();
        $data['bosses']['kaiser'] = ['health' => 1, 'attack' => 1, 'defense' => 1, 'win_xp' => 1, 'win_supplies' => 1];
        $cases['bosses.kaiser: config/story.php has no run with the boss kaiser.'] = $data;

        foreach ($cases as $expected => $numbers) {
            try {
                BossRules::fromBalance(new Balance($numbers), self::book());
                self::fail('Expected a refusal: ' . $expected);
            } catch (SettingsException $exception) {
                self::assertStringContainsString($expected, $exception->getMessage());
            }
        }
    }

    /**
     * Boss numbers that work, in the balance file's shape.
     *
     * @return array{
     *     bosses: array<string, array{health: int, attack: int, defense: int, win_xp: int, win_supplies: int}>,
     *     signatures: array{warned-strike: array{warn_percent: int, strike_percent: int, cover_block_percent: int}, extra-guard: array{below_percent: int, guard_damage: int, guard_rounds: int}},
     *     holdouts: array{fight_percent: int, pay_percent: int},
     * }
     */
    private static function data(): array
    {
        return [
            'bosses' => [
                'bakalar-boss' => ['health' => 90, 'attack' => 30, 'defense' => 6, 'win_xp' => 200, 'win_supplies' => 560],
                'city-hall-boss' => ['health' => 90, 'attack' => 30, 'defense' => 6, 'win_xp' => 200, 'win_supplies' => 555],
            ],
            'signatures' => [
                'warned-strike' => ['warn_percent' => 25, 'strike_percent' => 300, 'cover_block_percent' => 80],
                'extra-guard' => ['below_percent' => 50, 'guard_damage' => 20, 'guard_rounds' => 3],
            ],
            'holdouts' => ['fight_percent' => 67, 'pay_percent' => 88],
        ];
    }

    private static function book(): StoryBook
    {
        return Catalog::load(self::CONFIG)->story();
    }
}
