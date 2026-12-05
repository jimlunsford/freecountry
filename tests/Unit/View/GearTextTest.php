<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\View;

use FreeCountry\Balance\Balance;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Combat\CombatRules;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\Armory;
use FreeCountry\Game\Gear\GearItem;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Loadout;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\PlayerRules;
use FreeCountry\View\GearText;
use PHPUnit\Framework\TestCase;

/**
 * The words and numbers on the gear screens, with the sample content and config/balance.php.
 */
final class GearTextTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    public function testEveryItemTheGameKnowsHasItsNameAndCardLineInTheContent(): void
    {
        $text = self::text();

        foreach (self::armory()->items() as $id => $item) {
            self::assertSame(sprintf('Sample gear (%s)', $id), $text->name($item));
            self::assertSame($item->isDrop() ? 'Placeholder drop card line.' : 'Placeholder card line.', $text->card($item), $id);
        }
    }

    public function testWhatAnItemAddsInAFewWords(): void
    {
        $armory = self::armory();
        $text = self::text();

        self::assertSame('+7 Attack', $text->adds($armory->dutch(Slot::Weapon, 1)));
        self::assertSame('+8 Defense', $text->adds($armory->drop(Faction::IranCells, Slot::Armor, 5)));
        self::assertSame('Aimed shots +75% damage', $text->adds($armory->kit(KitKind::Scope, 2)));
        self::assertSame('Bandage +3% of full health', $text->adds($armory->kit(KitKind::TraumaKit, 3)));
        self::assertSame('+1 Defense', $text->adds($armory->kit(KitKind::Insert, 1)));
        self::assertSame('+10% events on patrol', $text->adds($armory->kit(KitKind::Radio, 2)));
    }

    public function testTheBadgesNameTheSlotTheLevelAndADropsSide(): void
    {
        $armory = self::armory();
        $text = self::text();

        self::assertSame(['Weapon', 'Level 3'], $text->badges($armory->dutch(Slot::Weapon, 2)));
        self::assertSame(['Armor', 'Level 9', 'La Llave'], $text->badges($armory->drop(Faction::LaLlave, Slot::Armor, 5)));
        self::assertSame(['Plate carrier insert 2', 'Level 7'], $text->badges($armory->kit(KitKind::Insert, 2)));
    }

    public function testAWeaponOrArmorSwapShowsAttackOrDefenseBeforeAndAfter(): void
    {
        $armory = self::armory();
        $stats = self::rules()->stats(5, null, $armory->dutchLoadout(5));

        self::assertSame(
            [['label' => 'Attack', 'from' => '18', 'to' => '19', 'change' => '+1', 'sign' => 1]],
            self::text()->changes($stats, $armory->drop(Faction::Russia, Slot::Weapon, 3)),
        );
        self::assertSame(
            [['label' => 'Defense', 'from' => '12', 'to' => '10', 'change' => '-2', 'sign' => -1]],
            self::text()->changes($stats, $armory->dutch(Slot::Armor, 1)),
            'A worse piece shows what it takes away.',
        );
        self::assertSame(
            [['label' => 'Attack', 'from' => '18', 'to' => '18', 'change' => 'No change', 'sign' => 0]],
            self::text()->changes($stats, $armory->dutch(Slot::Weapon, 3)),
        );
    }

    public function testAKitSwapShowsItsMovesNumberAndTheOldKitsToo(): void
    {
        $armory = self::armory();
        $rules = self::rules();
        $text = self::text();

        // No kit worn: a trauma kit 2 takes a level 5 player's bandage from 21 to 24 (15% and 17% of 140).
        $bare = $rules->stats(5, null, $armory->dutchLoadout(5));
        self::assertSame(
            [['label' => 'Bandage heals', 'from' => '21 health', 'to' => '24 health', 'change' => '+3', 'sign' => 1]],
            $text->changes($bare, $armory->kit(KitKind::TraumaKit, 2)),
        );

        // A scope 1 worn, a scope 2 in its place: the same move, better.
        $scoped = $rules->stats(5, null, $armory->dutchLoadout(5)->with($armory->kit(KitKind::Scope, 1)));
        self::assertSame(
            [['label' => 'Aimed shot damage', 'from' => '+100%', 'to' => '+125%', 'change' => '+25', 'sign' => 1]],
            $text->changes($scoped, $armory->kit(KitKind::Scope, 2)),
        );

        // A scope worn, a radio in its place: aimed shots lose the scope, patrols gain the radio.
        self::assertSame([
            ['label' => 'Aimed shot damage', 'from' => '+100%', 'to' => '+50%', 'change' => '-50', 'sign' => -1],
            ['label' => 'More events on patrol', 'from' => '+0%', 'to' => '+10%', 'change' => '+10', 'sign' => 1],
        ], $text->changes($scoped, $armory->kit(KitKind::Radio, 2)));

        // An insert adds to Defense, so a scope swapped for one shows Defense too.
        self::assertSame([
            ['label' => 'Aimed shot damage', 'from' => '+100%', 'to' => '+50%', 'change' => '-50', 'sign' => -1],
            ['label' => 'Defense', 'from' => '12', 'to' => '13', 'change' => '+1', 'sign' => 1],
        ], $text->changes($scoped, $armory->kit(KitKind::Insert, 1)));
        self::assertSame(['Defense from the insert', 5, '+%d'], $text->kitNumber(KitKind::Insert, 140, 5));
    }

    public function testAnItemMissingFromTheContentIsAMistake(): void
    {
        $item = new GearItem('no-such-pistol', 'drops-russia', Slot::Weapon, 1, attack: 8, tier: 1, faction: Faction::Russia);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('gear/drops-russia.json has no item no-such-pistol. Run bin/content-check.');

        self::text()->name($item);
    }

    public function testNoGearAtAllAddsNothing(): void
    {
        $stats = self::rules()->stats(1, null, Loadout::none());

        self::assertSame(
            [['label' => 'Attack', 'from' => '5', 'to' => '12', 'change' => '+7', 'sign' => 1]],
            self::text()->changes($stats, self::armory()->dutch(Slot::Weapon, 1)),
        );
    }

    private static function text(): GearText
    {
        return new GearText(
            new ContentLoader(self::ROOT . '/content-sample'),
            CombatRules::fromBalance(self::balance()),
        );
    }

    private static function armory(): Armory
    {
        return Armory::fromBalance(self::balance(), Catalog::load(self::ROOT . '/config'));
    }

    private static function rules(): PlayerRules
    {
        return PlayerRules::fromBalance(self::balance());
    }

    private static function balance(): Balance
    {
        return Balance::load(self::ROOT . '/config/balance.php');
    }
}
