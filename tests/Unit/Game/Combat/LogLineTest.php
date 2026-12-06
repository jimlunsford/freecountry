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
use FreeCountry\Game\Combat\SignatureMove;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\PlayerRules;
use FreeCountry\Game\RandomDice;
use PHPUnit\Framework\TestCase;

/**
 * The log's lines against the content check: every line the log can show is a list
 * bin/content-check asks for, and every line carries the numbers its list may use. A boss's
 * signature move's lines come up in the boss tests (CombatTest), since only a boss fight has them.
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
        $signature = array_values(array_filter($enemy, static fn (string $line): bool => LogLine::from($line)->isSignature()));
        $own = array_values(array_diff($enemy, $signature));
        self::assertSame(['contact', 'attack', 'down'], $own);
        self::assertSame([], array_diff($own, ContentContract::ENEMY_LINES));
        self::assertSame([], array_diff($own, ContentContract::BOSS_LINES), 'A boss has the enemy lines too.');

        // A boss's file has its signature move's lines: each move's, and no line two moves share.
        $moves = [];
        foreach (SignatureMove::cases() as $move) {
            $moves = [...$moves, ...array_map(static fn (LogLine $line): string => $line->value, $move->lines())];
        }
        self::assertSame($signature, $moves);
        self::assertSame(['warning', 'hit_open', 'hit_cover', 'call', 'guard_fires', 'guard_leaves'], $signature);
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

        $patrol = array_filter(LogLine::cases(), static fn (LogLine $line): bool => !$line->isSignature());
        self::assertCount(count($patrol), $seen, 'Every line but the signature moves\' came up.');
    }
}
