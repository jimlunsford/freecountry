<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Combat;

use FreeCountry\Account\Background;
use FreeCountry\Balance\Balance;
use FreeCountry\Content\ContentContract;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\Combat;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Combat\LogLine;
use FreeCountry\Game\Combat\Move;
use FreeCountry\Game\Combat\MoveResult;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Game\RandomDice;
use PHPUnit\Framework\TestCase;

/**
 * The log's lines against the content check: every line the log can show is a list
 * bin/content-check asks for, and every line carries the numbers its list may use.
 */
final class LogLineTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../../..';

    public function testTheContentCheckAsksForEveryLineTheLogShows(): void
    {
        $combatLog = [];
        $enemy = [];
        foreach (LogLine::cases() as $line) {
            if ($line->isEnemys()) {
                $enemy[] = $line->value;
            } else {
                $combatLog[] = $line->value;
            }
        }

        self::assertSame(ContentContract::DIALOGUE[LogLine::COMBAT_LOG], $combatLog);
        self::assertSame(['contact', 'attack', 'down'], $enemy);
        self::assertSame([], array_diff($enemy, ContentContract::ENEMY_LINES));
    }

    public function testEveryLineCarriesTheNumbersItsListMayUse(): void
    {
        $rules = CombatRules::fromBalance(Balance::load(self::ROOT . '/config/balance.php'));
        $players = PlayerRules::fromBalance(Balance::load(self::ROOT . '/config/balance.php'));
        $enemies = array_values(Catalog::load(self::ROOT . '/config')->enemies());
        $armory = Armory::fromBalance(Balance::load(self::ROOT . '/config/balance.php'), Catalog::load(self::ROOT . '/config'));
        $dice = RandomDice::seeded(3);
        $combat = new Combat($rules, $dice);

        $seen = [];
        for ($i = 0; $i < 300; $i++) {
            // Every other fight is a cop's, so the cop's line comes up too.
            $player = $players->stats(1, $i % 2 === 0 ? null : Background::Cop, $armory->dutchLoadout(1))->fighter(100, 40);
            $result = new MoveResult($combat->start($dice->one($enemies), $player, 0), $player);
            while ($result->fight->isOpen()) {
                $moves = array_values(array_filter(Move::cases(), static fn (Move $move): bool => $combat->allows($result->fight, $move, $result->player)));
                if ($moves === []) {
                    self::fail('An open fight allows no move.');
                }
                $result = $combat->play($result->fight, $dice->one($moves), $result->player, 0);
            }

            foreach ($result->fight->shownLog() as $entry) {
                $filled = ['enemy', ...array_keys($entry->values())];
                $fills = $entry->line->fills();
                sort($filled);
                sort($fills);
                self::assertSame($fills, $filled, $entry->line->value);
                $seen[$entry->line->value] = true;
            }
        }

        self::assertCount(count(LogLine::cases()), $seen, 'Every line came up.');
    }
}
