<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Game;

use FreeCountry\Game\Catalog;
use FreeCountry\Game\CatalogException;
use FreeCountry\Game\Combat\SignatureMove;
use FreeCountry\Game\Faction;
use FreeCountry\Game\Gear\KitKind;
use FreeCountry\Game\Gear\Slot;
use FreeCountry\Game\Role;
use FreeCountry\Game\Size;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CatalogTest extends TestCase
{
    private const ONE_WAY = ['first' => ['always' => ['gain_supplies' => 'small']]];

    private const TWO_WAY = ['first' => ['always' => []], 'second' => ['usually' => [], 'sometimes' => ['fight' => 'grunt']]];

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

    public function testLoadsTheStoryPath(): void
    {
        $catalog = Catalog::load(self::CONFIG);
        $story = $catalog->story();

        self::assertFalse($story->isEmpty());
        self::assertSame('set-2', $story->setOf('story-5'));
        self::assertNull($story->setOf('checkpoint'), 'A patrol event is in no set.');
        self::assertSame($story->events['story-3'], $catalog->event('story-3'), 'The catalog finds story events by id too.');
        self::assertArrayNotHasKey('story-3', $catalog->events(), 'But never picks one as a patrol event.');
        self::assertSame('bakalar', $story->firstRun()?->id);
        self::assertSame('bakalar-won', $story->firstRun()->wonCards());
        self::assertNotNull($story->night);
        self::assertSame('attack', $story->night->line(0));
        self::assertSame('finish', $story->night->line(4));
        self::assertNull($story->night->move(5), 'Five steps.');
        self::assertSame(['contact', 'attack', 'take_cover', 'bandage', 'aim', 'finish', 'win'], $story->night->lineLists());
    }

    public function testNoStoryFileMeansNoStory(): void
    {
        $story = Catalog::fromArrays(['grunt' => ['faction' => 'russia', 'role' => 'scout']], self::oneEvent())->story();

        self::assertTrue($story->isEmpty());
        self::assertSame([], $story->sets);
        self::assertNull($story->firstRun());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function storyMistakes(): iterable
    {
        $twoEvents = ['tip-off' => self::TWO_WAY, 'last-word' => self::ONE_WAY];

        yield 'a missing key' => [
            array_diff_key(self::story(), ['closing' => true]),
            'story.php: must hold events, sets, invasion_night, briefings, runs, boss_gear, closing, bounties, second_wind, in that order',
        ];
        yield 'an empty set' => [self::story(sets: ['set-1' => ['tip-off'], 'set-2' => []]), 'story.php: sets: set-2 must be a list of story event ids.'];
        yield 'an event in two sets' => [self::story(sets: ['set-1' => ['tip-off'], 'set-2' => ['tip-off', 'last-word']]), 'tip-off is in set-1 and set-2. Each event is in one set.'];
        yield 'an unknown event in a set' => [self::story(sets: ['set-1' => ['tip-off', 'rumor'], 'set-2' => ['last-word']]), 'set-1 holds "rumor", which is not a story event in events.'];
        yield 'a story event no set holds' => [self::story(events: $twoEvents + ['rumor' => self::ONE_WAY]), 'the story event rumor is in no set, so it would never show.'];
        yield 'a patrol event id' => [
            self::story(events: $twoEvents + ['ambush' => self::ONE_WAY], sets: ['set-1' => ['tip-off'], 'set-2' => ['last-word', 'ambush']]),
            'story.php: ambush is in events.php too. Each event id is used once.',
        ];
        yield 'a bad story effect' => [
            self::story(events: ['tip-off' => ['first' => ['always' => ['fight' => 'dragon']]], 'last-word' => self::ONE_WAY]),
            'story.php: events: tip-off, first, always: fight must name an enemy',
        ];
        yield 'too few briefings for the sets' => [
            self::story(events: $twoEvents + ['rumor' => self::ONE_WAY], sets: ['set-1' => ['tip-off'], 'set-2' => ['last-word'], 'set-3' => ['rumor']]),
            'There are 3 sets and 1 briefings.',
        ];
        yield 'a fall back step' => [self::story(night: self::night(steps: ['shoot' => 'attack', 'run' => 'fall-back'])), 'step "run" must ask for attack, aim, take-cover or bandage.'];
        yield 'a step named win' => [self::story(night: self::night(steps: ['win' => 'attack'])), 'step "win" needs a line list name'];
        yield 'a last step that is not an attack' => [self::story(night: self::night(steps: ['shoot' => 'attack', 'duck' => 'take-cover'])), 'the last step must ask for attack'];
        yield 'an unknown night enemy' => [self::story(night: self::night(enemy: 'dragon')), 'invasion_night: enemy must name an enemy from config/enemies.php.'];
        yield 'no card before the fight' => [self::story(night: self::night(fightAfter: 0)), 'fight_after must be a whole number, 1 or more'];
        yield 'one guard' => [self::story(runs: ['first-run' => self::bossRun(guards: ['grunt'])]), 'runs: first-run: guards must list 2 enemy ids.'];
        yield 'a boss that is an enemy' => [self::story(runs: ['first-run' => self::bossRun(boss: 'grunt')]), 'the boss grunt is in config/enemies.php.'];
        yield 'unknown boss gear' => [self::story(runs: ['first-run' => self::bossRun(gear: 'boss-sword')]), 'runs: first-run: gear must name boss gear from boss_gear.'];
        $places = 'runs: first-run: fights_after must list 3 whole numbers, 1 or more, rising or level: for each fight, the number of the card it follows.';
        yield 'two fight places' => [self::story(runs: ['first-run' => self::bossRun(fightsAfter: [2, 4])]), $places];
        yield 'a fight before the first card' => [self::story(runs: ['first-run' => self::bossRun(fightsAfter: [0, 4, 5])]), $places];
        yield 'fight places out of order' => [self::story(runs: ['first-run' => self::bossRun(fightsAfter: [4, 2, 5])]), $places];
        yield 'a fight place that is not a number' => [self::story(runs: ['first-run' => self::bossRun(fightsAfter: [2, '4', 5])]), $places];
        yield 'fight places by key' => [self::story(runs: ['first-run' => self::bossRun(fightsAfter: ['first' => 2, 'second' => 4, 'boss' => 5])]), $places];
        yield 'a run with no fight places' => [
            self::story(runs: ['first-run' => array_diff_key(self::bossRun(), ['fights_after' => true])]),
            'runs: first-run must hold guards, boss, fights_after, signature, gear, in that order, nothing else.',
        ];
        yield 'boss kit' => [self::story(bossGear: ['boss-rifle' => 'kit']), 'boss_gear: boss-rifle must be a "weapon" or "armor".'];
        yield 'boss gear config/gear.php has' => [
            self::story(runs: ['first-run' => self::bossRun(gear: 'farm-shotgun')], bossGear: ['farm-shotgun' => 'weapon']),
            'boss_gear: config/gear.php has farm-shotgun too.',
        ];
        yield 'bounties as a list' => [self::story(bounties: ['wins', 'no-bandage']), 'bounties must give each job, by id, its kind.'];
        yield 'no bounties' => [self::story(bounties: []), 'bounties must give each job, by id, its kind.'];
        yield 'a bounty with a bad id' => [self::story(bounties: ['Wins' => ['kind' => 'wins']]), 'bounties holds "Wins", which is not an id.'];
        yield 'a bounty with no kind' => [self::story(bounties: ['wins' => []]), 'bounties.wins needs a kind: wins, hits, events, stash.'];
        yield 'a bounty of no kind there is' => [self::story(bounties: ['wins' => ['kind' => 'kills']]), 'bounties.wins needs a kind'];
        yield 'a key its kind has not' => [self::story(bounties: ['events' => ['kind' => 'events', 'role' => 'scout']]), 'bounties.events: events jobs have no role.'];
        yield 'an unknown role' => [self::story(bounties: ['wins' => ['kind' => 'wins', 'role' => 'sniper']]), 'bounties.wins: role must be one of'];
        yield 'an unknown side' => [self::story(bounties: ['wins' => ['kind' => 'wins', 'sides' => ['mars']]]), 'bounties.wins'];
        yield 'without a move a job can be without' => [self::story(bounties: ['wins' => ['kind' => 'wins', 'without' => 'aim']]), 'bounties.wins: without must be bandage or fall-back.'];
        yield 'hits with no setup' => [self::story(bounties: ['hits' => ['kind' => 'hits']]), 'bounties.hits: setup must be aimed or steady.'];
        yield 'a bad second wind id' => [self::story(secondWind: 'Second Wind'), 'second_wind must be an id'];
    }

    /**
     * @param array<string, mixed> $story
     */
    #[DataProvider('storyMistakes')]
    public function testRefusesStoryMistakes(array $story, string $expected): void
    {
        $this->expectException(CatalogException::class);
        $this->expectExceptionMessage($expected);

        self::storyCatalog($story);
    }

    public function testASmallStoryLoads(): void
    {
        $story = self::storyCatalog(self::story())->story();

        self::assertSame(['set-1', 'set-2'], $story->setIds());
        self::assertSame(['briefing'], $story->briefings);
        $run = $story->runs['first-run'];
        self::assertSame(['grunt', 'grunt'], $run->guards);
        self::assertSame(SignatureMove::WarnedStrike, $run->signature);
        self::assertSame([2, 4, 5], $run->fightsAfter);

        // Its steps: each card, with each fight right after the card it follows, and the boss last.
        self::assertSame(5, $run->cards());
        self::assertSame(8, $run->steps());
        $steps = [];
        for ($step = 0; $step < $run->steps(); $step++) {
            $steps[] = $run->cardAt($step) !== null ? 'card ' . $run->cardAt($step) : 'fight ' . $run->fightAt($step);
        }
        self::assertSame(['card 1', 'card 2', 'fight 0', 'card 3', 'card 4', 'fight 1', 'card 5', 'fight 2'], $steps);
        self::assertSame(['grunt', 'grunt', 'big-boss'], array_map($run->enemyOf(...), [0, 1, 2]));
        self::assertTrue($run->isBoss(2));
        self::assertFalse($run->isBoss(1));
        self::assertSame(7, $run->fightStep(2));
        self::assertSame(3, $run->cardStep(3));
        self::assertNull($run->cardAt(8), 'Past the end.');
        self::assertNull($run->fightAt(8));

        // Two fights after one card: both follow it, in order.
        $level = self::storyCatalog(self::story(runs: ['first-run' => self::bossRun(fightsAfter: [2, 2, 4])]))->story()->runs['first-run'];
        self::assertSame([2, 3], [$level->fightStep(0), $level->fightStep(1)]);
        self::assertSame(6, $level->fightStep(2));
    }

    /**
     * @param array<string, mixed> $story
     */
    private static function storyCatalog(array $story): Catalog
    {
        return Catalog::fromArrays(
            ['grunt' => ['faction' => 'russia', 'role' => 'rifleman']],
            ['ambush' => ['fight' => ['always' => ['fight' => 'grunt']]]],
            ['dutch-weapons' => ['farm-shotgun' => ['slot' => 'weapon', 'tier' => 1]]],
            $story,
        );
    }

    /**
     * A small story: two story events in two sets, one briefing and one run. Each argument
     * replaces its part.
     *
     * @param array<array-key, mixed>|null $events
     * @param array<array-key, mixed>|null $sets
     * @param array<array-key, mixed>|null $night
     * @param array<array-key, mixed>|null $runs
     * @param array<array-key, mixed>|null $bossGear
     * @param array<array-key, mixed>|null $bounties
     * @return array<string, mixed>
     */
    private static function story(
        ?array $events = null,
        ?array $sets = null,
        ?array $night = null,
        ?array $runs = null,
        ?array $bossGear = null,
        ?array $bounties = null,
        string $secondWind = 'wind',
    ): array {
        return [
            'events' => $events ?? ['tip-off' => self::TWO_WAY, 'last-word' => self::ONE_WAY],
            'sets' => $sets ?? ['set-1' => ['tip-off'], 'set-2' => ['last-word']],
            'invasion_night' => $night ?? self::night(),
            'briefings' => ['briefing'],
            'runs' => $runs ?? ['first-run' => self::bossRun()],
            'boss_gear' => $bossGear ?? ['boss-rifle' => 'weapon'],
            'closing' => 'the-end',
            'bounties' => $bounties ?? ['wins' => ['kind' => 'wins'], 'no-bandage' => ['kind' => 'wins', 'without' => 'bandage']],
            'second_wind' => $secondWind,
        ];
    }

    /**
     * @param array<array-key, mixed> $steps
     * @return array<string, mixed>
     */
    private static function night(array $steps = ['shoot' => 'attack'], string $enemy = 'grunt', int $fightAfter = 1): array
    {
        return ['cards' => 'night', 'fight_after' => $fightAfter, 'enemy' => $enemy, 'lines' => 'night', 'steps' => $steps];
    }

    /**
     * @param list<string> $guards
     * @param array<array-key, mixed> $fightsAfter
     * @return array<string, mixed>
     */
    private static function bossRun(array $guards = ['grunt', 'grunt'], string $boss = 'big-boss', string $gear = 'boss-rifle', array $fightsAfter = [2, 4, 5]): array
    {
        return ['guards' => $guards, 'boss' => $boss, 'fights_after' => $fightsAfter, 'signature' => 'warned-strike', 'gear' => $gear];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function oneEvent(): array
    {
        return ['ambush' => ['fight' => ['always' => ['fight' => 'grunt']]]];
    }
}
