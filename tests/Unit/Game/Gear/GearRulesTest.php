<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game\Gear;

use FreeCountry\Balance\Balance;
use FreeCountry\Game\Gear\GearRules;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Patrol\Risk;
use FreeCountry\Support\SettingsException;
use PHPUnit\Framework\TestCase;

/**
 * The gear numbers in config/balance.php: the tiers, the drop bonus, the drop chances, the pack and
 * the kit grades.
 */
final class GearRulesTest extends TestCase
{
    private const BALANCE = __DIR__ . '/../../../../config/balance.php';

    public function testATiersLevelIsWhereItComesInAndEveryTwoLevelsBringOne(): void
    {
        $rules = self::rules();

        self::assertSame(5, $rules->tiers());
        self::assertSame([1, 3, 5, 7, 9], array_map($rules->tierLevel(...), range(1, 5)));
        self::assertSame([1, 1, 2, 2, 3, 3, 4, 4, 5, 5], array_map($rules->tier(...), range(1, 10)));
        self::assertSame(1, $rules->tier(0), 'Below level 1 is still tier 1.');
        self::assertSame(5, $rules->tier(11));
    }

    public function testEachTierAddsTheGearBudget(): void
    {
        $rules = self::rules();

        self::assertSame([7, 8, 9, 10, 11], array_map($rules->tierAttack(...), range(1, 5)));
        self::assertSame([3, 4, 5, 6, 7], array_map($rules->tierDefense(...), range(1, 5)));
        self::assertSame(1, $rules->dropBonus);
        self::assertSame(10, $rules->packSize);
    }

    public function testEachKitGradeHasALevelAndANumber(): void
    {
        $rules = self::rules();

        $grades = [];
        foreach (KitKind::cases() as $kind) {
            foreach (range(1, $rules->grades($kind)) as $grade) {
                $grades[$kind->value][] = [$rules->gradeLevel($kind, $grade), $rules->gradeBonus($kind, $grade)];
            }
        }

        self::assertSame([
            'scope' => [[1, 50], [5, 75], [9, 90]],
            'trauma-kit' => [[1, 1], [5, 2], [9, 3]],
            'insert' => [[3, 5], [7, 10]],
            'radio' => [[1, 5], [5, 10], [9, 15]],
        ], $grades);
    }

    public function testDropsAreRareAndRarerTheSaferTheRisk(): void
    {
        $rules = self::rules();

        self::assertSame([500, 55, 7], [$rules->dropOneIn(Risk::Quiet), $rules->dropOneIn(Risk::Patrol), $rules->dropOneIn(Risk::Hunt)]);
        self::assertEqualsWithDelta(1 / 55, $rules->dropChance(Risk::Patrol), 1e-12);

        $never = new GearRules([['level' => 1, 'attack' => 1, 'defense' => 1]], 0, 1, self::kit(), ['quiet' => 0, 'patrol' => 0, 'hunt' => 0], 10);
        self::assertSame(0.0, $never->dropChance(Risk::Hunt), '0 never drops.');
    }

    public function testATierOrGradeThatDoesNotExistIsAMistake(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Tier must be 1 to 5.');

        self::rules()->tierAttack(6);
    }

    public function testAKitGradeThatDoesNotExistIsAMistake(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Plate carrier insert grade must be 1 to 2.');

        self::rules()->gradeLevel(KitKind::Insert, 3);
    }

    public function testEveryBadNumberIsNamed(): void
    {
        $kit = self::kit();
        $kit['scope'] = [['level' => 2, 'bonus' => 50], ['level' => 2, 'bonus' => 40]];
        $kit['radio'] = [['level' => 1, 'bonus' => 101]];
        $kit['insert'] = [];

        try {
            new GearRules(
                [
                    ['level' => 2, 'attack' => 7, 'defense' => 3],
                    ['level' => 2, 'attack' => 6, 'defense' => -1],
                    ['level' => 12, 'attack' => 8, 'defense' => 4],
                ],
                -1,
                0,
                $kit,
                ['quiet' => 500, 'patrol' => -5],
                10,
            );
            self::fail('Bad numbers must be refused.');
        } catch (SettingsException $exception) {
            $message = $exception->getMessage();
        }

        foreach ([
            "The gear numbers in the balance file don't work:",
            'gear.tiers.1.level must be 1: every player starts with tier 1.',
            'gear.tiers.2.level must be above the tier before.',
            'gear.tiers.2.attack must not be below the tier before.',
            'gear.tiers.2.defense is -1. It must be 0 to 1000.',
            'gear.tiers.3.level is 12. It must be at most player.max_level, 10.',
            'gear.drop_bonus is -1. It must be 0 to 1000.',
            'gear.pack_size is 0. It must be 1 to 100.',
            'gear.drop_one_in.patrol is -5. It must be 0 to 1000000.',
            'gear.drop_one_in.hunt is missing.',
            'gear.kit.scope.2.level is 2. It must be 3 to 10.',
            'gear.kit.scope.2.aim_damage_percent is 40. It must be 50 to 1000.',
            'gear.kit.radio.1.event_percent is 101. It must be 1 to 100.',
            'gear.kit.insert needs at least one grade.',
        ] as $expected) {
            self::assertStringContainsString($expected, $message);
        }
        self::assertStringNotContainsString('gear.drop_one_in.quiet', $message);
    }

    public function testNoTiersIsAMistake(): void
    {
        $this->expectException(SettingsException::class);
        $this->expectExceptionMessage('gear.tiers needs at least one tier.');

        new GearRules([], 1, 10, self::kit(), ['quiet' => 1, 'patrol' => 1, 'hunt' => 1], 10);
    }

    public function testTheBalanceFileMustNumberItsTiersFrom1(): void
    {
        $settings = Balance::load(self::BALANCE);
        $data = [];
        foreach (['player', 'gear'] as $section) {
            $data[$section] = $settings->array($section);
        }
        $data['gear']['tiers'] = [0 => ['level' => 1, 'attack' => 7, 'defense' => 3]];

        $this->expectException(SettingsException::class);
        $this->expectExceptionMessage('gear.tiers must list its entries from 1, in order.');

        GearRules::fromBalance(new Balance($data));
    }

    private static function rules(): GearRules
    {
        return GearRules::fromBalance(Balance::load(self::BALANCE));
    }

    /**
     * One grade of every kind of kit, at level 1.
     *
     * @return array<string, list<array{level: int, bonus: int}>>
     */
    private static function kit(): array
    {
        $kit = [];
        foreach (KitKind::cases() as $kind) {
            $kit[$kind->value] = [['level' => 1, 'bonus' => 1]];
        }

        return $kit;
    }
}
