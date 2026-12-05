<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game;

use FreeCountry\Game\Catalog;
use FreeCountry\Game\CatalogException;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Role;
use FreeCountry\Game\Size;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CatalogTest extends TestCase
{
    private const CONFIG = __DIR__ . '/../../../config';

    public function testLoadsTheTwentyFourEnemies(): void
    {
        $enemies = Catalog::load(self::CONFIG)->enemies();

        self::assertSame([
            'recon-scout', 'motor-rifleman', 'dog-team', 'vdv-paratrooper',
            'halcon', 'sicario', 'enforcer', 'monstruo-crew',
            'pathfinder', 'pla-infantryman', 'drone-operator', 'rocket-team',
            'infiltrator', 'kpa-rifleman', 'raider', 'shock-trooper',
            'cell-lookout', 'insurgent-rifleman', 'saboteur', 'sniper-team',
            'spotter', 'gunrunner', 'smuggler', 'breacher',
        ], array_keys($enemies));

        // Each side fields one enemy in each role.
        foreach (Faction::cases() as $faction) {
            $roles = [];
            foreach ($enemies as $enemy) {
                if ($enemy->faction === $faction) {
                    $roles[] = $enemy->role;
                }
            }
            self::assertSame(Role::cases(), $roles, $faction->value);
        }
    }

    public function testLoadsTheFortyEvents(): void
    {
        $catalog = Catalog::load(self::CONFIG);

        self::assertCount(40, $catalog->events());
        self::assertSame('cellar-door', array_key_first($catalog->events()));
        self::assertSame('ten-minutes', array_key_last($catalog->events()));
    }

    /**
     * The batch's own count: 16 events that help, 5 that hurt, 16 with a choice and 3 straight
     * fights.
     */
    public function testTheEventsMatchTheBatchSummary(): void
    {
        $kinds = ['help' => 0, 'hurt' => 0, 'choice' => 0, 'fight' => 0];
        foreach (Catalog::load(self::CONFIG)->events() as $event) {
            if (count($event->choices) > 1) {
                $kinds['choice']++;
                continue;
            }

            $choice = $event->choices[0];
            $result = $choice->usually;
            self::assertSame(
                $result->fight !== null ? 'fight' : 'move-on',
                $choice->id,
                $event->id . ' has no choice in the story, so it gets "Fight" or "Move on".',
            );
            self::assertFalse($choice->isTwoWay(), $event->id);
            match (true) {
                $result->fight !== null => $kinds['fight']++,
                $result->gives() && !$result->costs() => $kinds['help']++,
                $result->costs() && !$result->gives() => $kinds['hurt']++,
                default => self::fail($event->id . ' neither helps, hurts nor fights.'),
            };
        }

        self::assertSame(['help' => 16, 'hurt' => 5, 'choice' => 16, 'fight' => 3], $kinds);
    }

    /**
     * Russia's and El Corredor's enemies. The other four factions stay off patrol until prompt 2
     * of Phase 3 sets the faction mix, and no event names them yet.
     */
    public function testEveryEnemyOfRussiaAndElCorredorCanBeMetThroughAnEvent(): void
    {
        $catalog = Catalog::load(self::CONFIG);

        $fought = [];
        foreach ($catalog->events() as $event) {
            foreach ($event->choices as $choice) {
                foreach ([$choice->usually, $choice->sometimes] as $outcome) {
                    if ($outcome?->fight !== null) {
                        $fought[$outcome->fight] = true;
                    }
                }
            }
        }

        $onPatrol = [];
        foreach ($catalog->enemies() as $id => $enemy) {
            if (in_array($enemy->faction, [Faction::Russia, Faction::ElCorredor], true)) {
                $onPatrol[] = $id;
            }
        }
        self::assertEqualsCanonicalizing($onPatrol, array_keys($fought));
    }

    public function testReadsAChoicesResults(): void
    {
        $catalog = Catalog::load(self::CONFIG);

        $wait = $catalog->event('checkpoint')->choice('wait-in-line');
        self::assertNotNull($wait);
        self::assertTrue($wait->isTwoWay());
        self::assertTrue($wait->usually->isNothing());
        self::assertSame(Size::Small, $wait->sometimes?->loseSupplies);

        $dig = $catalog->event('rubble')->choice('dig');
        self::assertNotNull($dig);
        self::assertFalse($dig->isTwoWay());
        self::assertSame(Size::Small, $dig->usually->loseHealth);
        self::assertSame(Size::Small, $dig->usually->gainSupplies);

        self::assertSame('monstruo-crew', $catalog->event('wide-tracks')->choice('follow')?->usually->fight);
        self::assertNull($catalog->event('wide-tracks')->choice('nope'));
        self::assertSame(['follow', 'note-it'], $catalog->event('wide-tracks')->choiceIds());
        self::assertSame(Role::Heavy, $catalog->enemy('monstruo-crew')->role);
    }

    public function testAnUnknownIdIsAnError(): void
    {
        $this->expectException(CatalogException::class);

        Catalog::load(self::CONFIG)->event('no-such-event');
    }

    public function testAMissingFileIsAnError(): void
    {
        $this->expectException(CatalogException::class);
        $this->expectExceptionMessage('Game logic file not found');

        Catalog::load('/no/such/config');
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, array<array-key, mixed>, string}>
     */
    public static function mistakes(): iterable
    {
        $enemies = ['grunt' => ['faction' => 'russia', 'role' => 'rifleman']];
        $event = static fn (array $choices): array => ['ambush' => $choices];

        yield 'no enemies' => [[], $event(['go' => ['always' => []]]), 'enemies.php: no enemies.'];
        yield 'bad enemy id' => [['Grunt' => $enemies['grunt']], $event(['go' => ['always' => []]]), '"Grunt" is not an id'];
        yield 'digits only' => [['123' => $enemies['grunt']], $event(['go' => ['always' => []]]), '"123" is not an id'];
        yield 'unknown faction' => [['grunt' => ['faction' => 'mars', 'role' => 'rifleman']], $event(['go' => ['always' => []]]), 'grunt has an unknown faction'];
        yield 'unknown role' => [['grunt' => ['faction' => 'russia', 'role' => 'cook']], $event(['go' => ['always' => []]]), 'grunt has an unknown role'];
        yield 'extra enemy field' => [['grunt' => ['faction' => 'russia', 'role' => 'rifleman', 'hp' => 9]], $event(['go' => ['always' => []]]), 'must hold "faction" and then "role"'];
        yield 'no events' => [$enemies, [], 'events.php: no events.'];
        yield 'no choices' => [$enemies, $event([]), 'ambush must hold 1 to 4 choices'];
        yield 'five choices' => [$enemies, $event(['a' => ['always' => []], 'b' => ['always' => []], 'c' => ['always' => []], 'd' => ['always' => []], 'e' => ['always' => []]]), 'ambush must hold 1 to 4 choices'];
        yield 'choices as a list' => [$enemies, $event([['always' => []]]), 'ambush must hold 1 to 4 choices'];
        yield 'bad choice id' => [$enemies, $event(['Go!' => ['always' => []]]), '"Go!" is not an id'];
        yield 'usually alone' => [$enemies, $event(['go' => ['usually' => []]]), 'give one result, "always", or two'];
        yield 'always and sometimes' => [$enemies, $event(['go' => ['always' => [], 'sometimes' => []]]), 'give one result, "always", or two'];
        yield 'effects as a list' => [$enemies, $event(['go' => ['always' => ['gain_supplies']]]), 'must be a list of effects'];
        yield 'unknown effect' => [$enemies, $event(['go' => ['always' => ['gain_xp' => 'small']]]), 'unknown effect "gain_xp"'];
        yield 'unknown size' => [$enemies, $event(['go' => ['always' => ['gain_supplies' => 'huge']]]), 'gain_supplies must be "small" or "medium"'];
        yield 'a number for a size' => [$enemies, $event(['go' => ['always' => ['lose_health' => 5]]]), 'lose_health must be "small" or "medium"'];
        yield 'unknown enemy' => [$enemies, $event(['go' => ['usually' => [], 'sometimes' => ['fight' => 'dragon']]]), 'fight must name an enemy'];
        yield 'a fight and more' => [$enemies, $event(['go' => ['always' => ['fight' => 'grunt', 'gain_supplies' => 'small']]]), 'a fight is the whole result'];
    }

    /**
     * @param array<array-key, mixed> $enemies
     * @param array<array-key, mixed> $events
     */
    #[DataProvider('mistakes')]
    public function testRefusesMistakes(array $enemies, array $events, string $expected): void
    {
        $this->expectException(CatalogException::class);
        $this->expectExceptionMessage($expected);

        Catalog::fromArrays($enemies, $events);
    }

    public function testReportsEveryMistakeAtOnce(): void
    {
        try {
            Catalog::fromArrays(
                ['grunt' => ['faction' => 'mars', 'role' => 'cook']],
                ['ambush' => ['go' => ['always' => ['gain_xp' => 'small']], 'run' => ['usually' => []]]],
            );
            self::fail('The mistakes were not caught.');
        } catch (CatalogException $exception) {
            self::assertCount(4, explode("\n", $exception->getMessage()), $exception->getMessage());
        }
    }

    public function testLoadsTheGearIdsByFile(): void
    {
        $catalog = Catalog::load(self::CONFIG);
        $gear = $catalog->gear();

        self::assertSame(['farm-shotgun', 'deer-rifle', 'patrol-carbine', 'captured-akm', 'm4-carbine'], $gear['dutch-weapons']);
        self::assertContains('ak-74m', $gear['drops-russia']);
        self::assertContains('6b23-vest', $gear['drops-russia']);
        self::assertSame([], Catalog::fromArrays(['grunt' => ['faction' => 'russia', 'role' => 'scout']], self::oneEvent())->gear(), 'No gear file, no gear.');

        // Each item's slot and its tier, or its kit's kind and grade, and a drop's side.
        $items = $catalog->gearItems();
        self::assertSame(array_merge(...array_values($gear)), array_keys($items), 'The same ids, in the same order.');
        $rifle = $items['deer-rifle'];
        self::assertSame(['dutch-weapons', Slot::Weapon, 2, null], [$rifle->file, $rifle->slot, $rifle->tier, $rifle->faction]);
        $vest = $items['6b23-vest'];
        self::assertSame([Slot::Armor, Faction::Russia], [$vest->slot, $vest->faction]);
        $scope = $items['hunting-scope'];
        self::assertSame([Slot::Kit, KitKind::Scope, 2, null], [$scope->slot, $scope->kit, $scope->grade, $scope->tier]);
    }

    public function testRefusesGearMistakesAllAtOnce(): void
    {
        try {
            Catalog::fromArrays(['grunt' => ['faction' => 'russia', 'role' => 'scout']], self::oneEvent(), [
                'Bad File' => ['rifle' => ['slot' => 'weapon', 'tier' => 1]],
                'empty' => [],
                'listed' => ['rifle'],
                'odd' => [
                    'Rifle' => ['slot' => 'weapon', 'tier' => 1],
                    'no-slot' => ['tier' => 1],
                    'boot' => ['slot' => 'feet', 'tier' => 1],
                    'zero' => ['slot' => 'armor', 'tier' => 0],
                    'spy' => ['slot' => 'armor', 'tier' => 1, 'faction' => 'mars'],
                    'extra' => ['slot' => 'weapon', 'tier' => 1, 'price' => 5],
                    'lens' => ['slot' => 'kit', 'kit' => 'telescope', 'grade' => 0],
                    'bare-kit' => ['slot' => 'kit', 'grade' => 1],
                ],
                'first' => ['vest' => ['slot' => 'armor', 'tier' => 1]],
                'second' => ['vest' => ['slot' => 'armor', 'tier' => 2]],
            ]);
            self::fail('The mistakes were not caught.');
        } catch (CatalogException $exception) {
            $message = $exception->getMessage();
        }

        foreach ([
            'gear.php: "Bad File" is not an id.',
            'gear.php: empty must hold its items, keyed by item id.',
            'gear.php: listed must hold its items, keyed by item id.',
            'gear.php: odd holds "Rifle", which is not an id.',
            'gear.php: odd, no-slot: give its slot first: "weapon", "armor" or "kit".',
            'gear.php: odd, boot: give its slot first: "weapon", "armor" or "kit".',
            'gear.php: odd, zero: tier must be a whole number, 1 or more.',
            'gear.php: odd, spy: has an unknown faction.',
            'gear.php: odd, extra: a weapon or armor holds "slot" and "tier", and "faction" for a drop, nothing else.',
            'gear.php: odd, lens: kit must be "scope", "trauma-kit", "insert" or "radio".',
            'gear.php: odd, lens: grade must be a whole number, 1 or more.',
            'gear.php: odd, bare-kit: kit holds "slot", "kit" and then "grade", nothing else.',
            'gear.php: second holds "vest", which first holds too. Each item id is used once.',
        ] as $expected) {
            self::assertStringContainsString($expected, $message);
        }
    }

    public function testAcceptsAWellFormedCatalog(): void
    {
        $catalog = Catalog::fromArrays(
            ['grunt' => ['faction' => 'el-corredor', 'role' => 'scout']],
            ['ambush' => [
                'fight' => ['always' => ['fight' => 'grunt']],
                'hide' => ['usually' => [], 'sometimes' => ['lose_health' => 'medium', 'lose_supplies' => 'small']],
            ]],
        );

        self::assertSame(Faction::ElCorredor, $catalog->enemy('grunt')->faction);
        $hide = $catalog->event('ambush')->choice('hide');
        self::assertNotNull($hide);
        self::assertSame(Size::Medium, $hide->sometimes?->loseHealth);
        self::assertTrue($hide->sometimes->costs());
        self::assertFalse($hide->sometimes->gives());
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function oneEvent(): array
    {
        return ['ambush' => ['fight' => ['always' => ['fight' => 'grunt']]]];
    }
}
