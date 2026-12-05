<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Content;

use FreeCountry\Account\Background;
use FreeCountry\Content\ContentContract;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Controller\ShopController;
use FreeCountry\Game\Catalog;
use FreeCountry\Game\Shop\ShopRefusal;
use FreeCountry\Tests\Support\TempDirectory;
use PHPUnit\Framework\TestCase;

final class ContentContractTest extends TestCase
{
    use TempDirectory;

    private const SAMPLE = __DIR__ . '/../../../content-sample';

    private const CONFIG = __DIR__ . '/../../../config';

    public function testTheSampleContentHoldsEverythingTheGameReads(): void
    {
        self::assertSame([], ContentContract::problems(new ContentLoader(self::SAMPLE), Catalog::load(self::CONFIG)));
    }

    public function testTheLogicAndTheSampleContentNameTheSameIds(): void
    {
        $content = new ContentLoader(self::SAMPLE);
        $catalog = Catalog::load(self::CONFIG);

        $logic = array_keys($catalog->events());
        sort($logic);
        self::assertSame($logic, $content->ids('events'));

        foreach ($catalog->events() as $id => $event) {
            self::assertSame(
                $event->choiceIds(),
                array_column($content->event($id)['choices'], 'id'),
                'The choices of ' . $id,
            );
        }

        foreach (array_keys($catalog->enemies()) as $id) {
            self::assertContains($id, $content->ids('dialogue'), 'Every enemy has a dialogue file.');
        }

        $gear = array_keys($catalog->gear());
        sort($gear);
        self::assertSame($gear, $content->ids('gear'));
        foreach ($catalog->gear() as $id => $items) {
            self::assertSame($items, array_column($content->gear($id)['items'], 'id'), 'The items of ' . $id);
        }

        $backgrounds = $content->dialogue(ContentContract::BACKGROUNDS)['lines'];
        foreach (Background::cases() as $background) {
            self::assertArrayHasKey($background->value, $backgrounds, 'Every background has a card.');
            self::assertArrayHasKey($background->value . '_bonus', $backgrounds, 'And its bonus in plain words.');
        }
    }

    public function testTheLogicNamesThe24EnemiesAndTheBatchsGear(): void
    {
        $catalog = Catalog::load(self::CONFIG);

        self::assertCount(24, $catalog->enemies());
        self::assertSame([
            'dutch-weapons', 'dutch-armor', 'kit-scope', 'kit-trauma-kit', 'kit-insert', 'kit-radio',
            'drops-russia', 'drops-el-corredor', 'drops-china', 'drops-north-korea', 'drops-iran-cells', 'drops-la-llave',
        ], array_keys($catalog->gear()));
        foreach ($catalog->gear() as $id => $items) {
            $count = match (true) {
                str_starts_with($id, 'dutch-') => 5,
                str_starts_with($id, 'drops-') => 10,
                default => count($items),
            };
            self::assertCount($count, $items, $id . ': five tiers, and a weapon and an armor at each for a faction.');
        }
        self::assertCount(11, array_merge(...array_values(array_filter(
            $catalog->gear(),
            static fn (string $id): bool => str_starts_with($id, 'kit-'),
            ARRAY_FILTER_USE_KEY,
        ))), 'Four kinds of kit in two or three grades.');
    }

    public function testGearFilesMustMatchTheLogic(): void
    {
        $dir = $this->content([
            'gear/dutch-weapons.json' => '{"id": "dutch-weapons", "card": "C", "items": [{"id": "deer-rifle", "name": "N"}, {"id": "farm-shotgun", "name": "N"}]}',
            'gear/attic.json' => '{"id": "attic", "card": "C", "items": [{"id": "broom", "name": "N"}]}',
            'gear/kit-radio.json' => '{"id": "kit-radio", "items": [{"id": "walkie-talkie", "name": "Talkie {cost}", "card": "Channel {supplies}."}]}',
        ]);

        $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());

        foreach ([
            'gear/drops-russia.json is missing. config/gear.php has it.',
            'gear/attic.json: config/gear.php has no "attic", so the game would never show it.',
            'gear/dutch-weapons.json: the items must be farm-shotgun, deer-rifle, in that order, as in config/gear.php. They are deer-rifle, farm-shotgun.',
            'gear/kit-radio.json: {cost} would show as written. The game fills in no placeholders here.',
            'gear/kit-radio.json: {supplies} would show as written. The game fills in no placeholders here.',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
        self::assertStringNotContainsString('gear/kit-radio.json is missing', implode("\n", $problems));
    }

    public function testTheNewListsGetOnlyTheirOwnPlaceholders(): void
    {
        $dir = $this->content([
            'dialogue/dutch.json' => (string) json_encode([
                'id' => 'dutch',
                'speaker' => 'Dutch',
                'lines' => [
                    'walk_in' => ['In, {cost}.'],
                    'buy' => ['Sold for {cost}.'],
                    'sell' => ['{supplies}. Take it.', 'Worth {cost}.'],
                    'cant_afford' => ['That is {cost}.', 'You have {supplies}.'],
                ],
            ]),
            'dialogue/aid-station.json' => (string) json_encode([
                'id' => 'aid-station',
                'speaker' => 'Reyes',
                'lines' => [
                    'partial_heal' => ['{heal} health for {cost} supplies.', 'At {hp} now.'],
                    'patrol_open' => ['Finish it, {heal}.'],
                ],
            ]),
            'dialogue/level-up.json' => '{"id": "level-up", "speaker": "L", "lines": {"banner": ["Level {xp}."]}}',
            'dialogue/safehouse.json' => '{"id": "safehouse", "speaker": "S", "lines": {"walk_in": ["A basement, {hp}."]}}',
            'dialogue/backgrounds.json' => '{"id": "backgrounds", "speaker": "B", "lines": {"cop": ["Badge {xp}."], "cop_bonus": ["Moves first, {enemy}."]}}',
        ]);

        $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());

        foreach ([
            'dialogue/dutch.json "walk_in": {cost} would show as written. The game fills in no placeholders here.',
            'dialogue/dutch.json "sell": {cost} would show as written. The game fills in only {supplies} here.',
            'dialogue/dutch.json "cant_afford": {supplies} would show as written. The game fills in only {cost} here.',
            'dialogue/aid-station.json "partial_heal": {hp} would show as written. The game fills in only {heal}, {cost} here.',
            'dialogue/aid-station.json "patrol_open": {heal} would show as written. The game fills in no placeholders here.',
            'dialogue/level-up.json "banner": {xp} would show as written. The game fills in no placeholders here.',
            'dialogue/safehouse.json "walk_in": {hp} would show as written. The game fills in no placeholders here.',
            'dialogue/backgrounds.json "cop": {xp} would show as written. The game fills in no placeholders here.',
            'dialogue/backgrounds.json "cop_bonus": {enemy} would show as written. The game fills in no placeholders here.',
            'dialogue/dutch.json: no "walk_in_mechanic" lines. The game reads them.',
            'dialogue/backgrounds.json: no "nurse_bonus" lines. The game reads them.',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
        $placeholders = implode("\n", $problems);
        foreach (['"buy"', '"sell": {supplies}', '"cant_afford": {cost}', '"partial_heal": {heal}', '"partial_heal": {cost}'] as $fine) {
            self::assertStringNotContainsString($fine, $placeholders, $fine . ' uses only what the game fills in.');
        }
    }

    public function testEveryListOfDutchsLinesIsCheckedWithItsOwnPlaceholders(): void
    {
        // What the shop fills in each list: a price in buy and cant_afford, what Dutch pays in sell.
        $shopFills = [
            'walk_in' => [],
            'walk_in_mechanic' => [],
            'buy' => ['cost'],
            'sell' => ['supplies'],
            'cant_afford' => ['cost'],
            'level_locked' => [],
            'pack_full' => [],
            'new_stock' => [],
        ];

        // Dutch answers a refusal from a list the shop reads.
        foreach (ShopRefusal::cases() as $refusal) {
            $line = $refusal->line();
            if ($line !== null) {
                self::assertContains($line, ShopController::LINES, "Dutch's answer to " . $refusal->name);
            }
        }

        // Each list missing in turn: the check names it and nothing else, so it holds the content
        // to exactly the lists the shop reads.
        foreach (ShopController::LINES as $missing) {
            $lines = array_fill_keys(array_values(array_diff(ShopController::LINES, [$missing])), ['Fine.']);
            $dir = $this->content(['dialogue/dutch.json' => (string) json_encode(['id' => 'dutch', 'speaker' => 'Dutch', 'lines' => $lines])]);

            $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());

            $dutch = array_values(array_filter($problems, static fn (string $problem): bool => str_starts_with($problem, 'dialogue/dutch.json')));
            self::assertSame([sprintf('dialogue/dutch.json: no "%s" lines. The game reads them.', $missing)], $dutch, 'Lines with no placeholders are fine.');
        }

        // Every list with a line that uses {cost}, {supplies} and {hp}: only what the shop fills in
        // passes, list by list. The sample content has every list: it passes the whole check.
        $lines = array_fill_keys(ShopController::LINES, ['{cost} and {supplies} at {hp}.']);
        $dir = $this->content(['dialogue/dutch.json' => (string) json_encode(['id' => 'dutch', 'speaker' => 'Dutch', 'lines' => $lines])]);
        $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());
        $flagged = 0;

        foreach (ShopController::LINES as $key) {
            $fills = $shopFills[$key];
            foreach (['cost', 'supplies', 'hp'] as $name) {
                $expected = sprintf('dialogue/dutch.json "%s": {%s} would show as written. The game fills in %s here.', $key, $name, $fills === [] ? 'no placeholders' : 'only {' . implode('}, {', $fills) . '}');
                if (in_array($name, $fills, true)) {
                    self::assertStringNotContainsString(sprintf('"%s": {%s}', $key, $name), implode("\n", $problems), "{$key} fills {{$name}}.");
                } else {
                    self::assertContains($expected, $problems);
                    $flagged++;
                }
            }
        }
        self::assertSame(21, $flagged, 'Three placeholders in each of 8 lists, less the 3 the shop fills.');
        self::assertCount($flagged, array_filter($problems, static fn (string $problem): bool => str_starts_with($problem, 'dialogue/dutch.json "')), 'Nothing else is flagged.');
    }

    public function testReportsWhatAFolderIsMissing(): void
    {
        $dir = $this->content([
            'story/intro.json' => '{"id": "intro", "title": "T", "paragraphs": ["P"]}',
            'dialogue/harlan.json' => '{"id": "harlan", "speaker": "S", "lines": {"briefing": ["L"]}}',
            'dialogue/grunt.json' => '{"id": "grunt", "speaker": "S", "lines": {"card": ["C"], "contact": ["C"], "attack": ["A"], "down": ["D"]}}',
            'events/ambush.json' => self::event('ambush', ['hide' => ['L'], 'flee' => ['L']]),
            'events/stray.json' => self::event('stray', ['move-on' => []]),
        ]);

        $problems = implode("\n", ContentContract::problems(new ContentLoader($dir), self::catalog()));

        foreach ([
            'story/intercept.json is missing.',
            'filters/slurs.json is missing.',
            'filters/reserved-names.json is missing.',
            'dialogue/starikov.json is missing.',
            'dialogue/grunt.json: no "name_in_line". The game puts it in place of {enemy}',
            'dialogue/harlan.json: no "standing_orders" lines.',
            'events/quiet.json is missing. config/events.php has this event.',
            'events/stray.json: config/events.php has no event "stray"',
            'events/ambush.json: no choice "fight".',
            'events/ambush.json: choice "flee" is not in config/events.php.',
        ] as $expected) {
            self::assertStringContainsString($expected, $problems);
        }
    }

    public function testSometimesLinesNeedATwoWayChoice(): void
    {
        $dir = $this->content(['events/ambush.json' => (string) json_encode([
            'id' => 'ambush',
            'title' => 'T',
            'text' => ['P'],
            'choices' => [
                ['id' => 'fight', 'label' => 'A', 'sometimes' => ['Never shown']],
                ['id' => 'hide', 'label' => 'B', 'text' => ['L'], 'sometimes' => ['Shown a quarter of the time']],
            ],
        ])]);

        $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());

        self::assertContains(
            'events/ambush.json: choice "fight" has "sometimes" lines, but config/events.php says it always ends the same way.',
            $problems,
        );
        self::assertStringNotContainsString('choice "hide"', implode("\n", $problems));
    }

    public function testOnlyKnownPlaceholders(): void
    {
        $dir = $this->content([
            'dialogue/grunt.json' => (string) json_encode([
                'id' => 'grunt',
                'speaker' => 'S',
                'lines' => ['card' => ['C'], 'contact' => ['C'], 'attack' => ['Hits for {dmg}.', 'Hits for {damage}.'], 'down' => ['D']],
            ]),
            'events/quiet.json' => self::event('quiet', ['move-on' => []], 'Nothing for {days} days.'),
        ]);

        $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());

        self::assertContains(
            'dialogue/grunt.json "attack": unknown placeholder {damage}. The game fills in only {enemy}, {dmg}, {heal}, {cost}, {hp}, {xp}, {supplies}.',
            $problems,
        );
        self::assertStringContainsString('events/quiet.json: unknown placeholder {days}.', implode("\n", $problems));
        self::assertStringNotContainsString('placeholder {dmg}', implode("\n", $problems));
    }

    public function testEachListMayUseOnlyThePlaceholdersTheGameFillsThere(): void
    {
        $dir = $this->content([
            'dialogue/grunt.json' => (string) json_encode([
                'id' => 'grunt',
                'speaker' => 'S',
                'name_in_line' => 'the grunt',
                'lines' => ['card' => ['{enemy} waits.'], 'contact' => ['{enemy} at {hp}.'], 'attack' => ['Hit for {dmg}.', 'Costs {cost}.'], 'down' => ['D']],
            ]),
            'dialogue/combat-log.json' => (string) json_encode([
                'id' => 'combat-log',
                'speaker' => 'Log',
                'lines' => [
                    'attack_hit' => ['You hit {enemy} for {dmg}.'],
                    'attack_miss' => ['You miss {enemy} by {dmg}.'],
                    'bandage' => ['+{heal} for {cost}, {hp} now.'],
                    'bandage_empty' => ['Not enough: {cost}.', 'Healed {heal}.'],
                ],
            ]),
            'dialogue/after-the-fight.json' => (string) json_encode([
                'id' => 'after-the-fight',
                'speaker' => 'Result',
                'lines' => ['win' => ['{enemy} is down. {xp} XP, {supplies} supplies.'], 'lose' => ['Lost {supplies}.'], 'fell_back' => ['F'], 'out_until_reset' => ['O']],
            ]),
            'dialogue/starikov.json' => '{"id": "starikov", "speaker": "S", "lines": {"loudspeaker": ["Day {xp}."]}}',
            'dialogue/aid-station.json' => '{"id": "aid-station", "speaker": "S", "lines": {"healed": ["{heal} back for {cost}."], "full_health": ["Full at {hp}."]}}',
            'events/quiet.json' => self::event('quiet', ['move-on' => ['{enemy} runs off.']]),
        ]);

        $problems = ContentContract::problems(new ContentLoader($dir), self::catalog());

        foreach ([
            'dialogue/grunt.json "attack": {cost} would show as written. The game fills in only {enemy}, {hp}, {dmg} here.',
            'dialogue/combat-log.json "attack_miss": {dmg} would show as written. The game fills in only {enemy}, {hp} here.',
            'dialogue/combat-log.json "bandage_empty": {heal} would show as written. The game fills in only {enemy}, {hp}, {cost} here.',
            'dialogue/after-the-fight.json "lose": {supplies} would show as written. The game fills in only {enemy} here.',
            'dialogue/starikov.json "loudspeaker": {xp} would show as written. The game fills in no placeholders here.',
            'dialogue/aid-station.json "full_health": {hp} would show as written. The game fills in no placeholders here.',
            'events/quiet.json: {enemy} would show as written. The game fills in no placeholders here.',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
        $placeholders = implode("\n", array_filter($problems, static fn (string $problem): bool => str_contains($problem, 'would show as written')));
        foreach (['grunt.json "card"', 'grunt.json "contact"', '"attack_hit"', '"bandage":', 'after-the-fight.json "win"', 'aid-station.json "healed"'] as $fine) {
            self::assertStringNotContainsString($fine, $placeholders, $fine . ' uses only what the game fills in.');
        }
    }

    public function testTheFillsCoverEveryListTheScreensRead(): void
    {
        $fills = ContentContract::fills(self::catalog());

        self::assertSame(ContentContract::DIALOGUE['combat-log'], array_keys($fills['combat-log']));
        self::assertSame(ContentContract::DIALOGUE['after-the-fight'], array_keys($fills['after-the-fight']));
        self::assertSame(ContentContract::DIALOGUE['aid-station'], array_keys($fills['aid-station']));
        self::assertSame(ContentContract::ENEMY_LINES, array_keys($fills['grunt']));
        self::assertSame(['enemy', 'hp', 'dmg'], $fills['grunt']['attack']);
        self::assertSame(['enemy', 'xp', 'supplies'], $fills['after-the-fight']['win']);
        self::assertSame(['cost', 'heal'], $fills['aid-station']['healed']);
        self::assertSame(['heal', 'cost'], $fills['aid-station']['partial_heal']);
        self::assertSame([], $fills['aid-station']['hurt']);
        self::assertSame(ContentContract::DIALOGUE['dutch'], array_keys($fills['dutch']));
        self::assertSame(['supplies'], $fills['dutch']['sell']);
        self::assertSame(['cost'], $fills['dutch']['cant_afford']);
        self::assertSame(ContentContract::dialogue(self::catalog())['backgrounds'], array_keys($fills['backgrounds']));
    }

    public function testTheGameReadsTheEnemiesDialogueToo(): void
    {
        $files = ContentContract::dialogue(self::catalog());

        self::assertSame(ContentContract::ENEMY_LINES, $files['grunt']);
        self::assertSame(['loudspeaker'], $files['starikov']);
        self::assertSame(
            ['mechanic', 'mechanic_bonus', 'nurse', 'nurse_bonus', 'hunter', 'hunter_bonus', 'cop', 'cop_bonus',
                'veteran', 'veteran_bonus', 'farmer', 'farmer_bonus', 'firefighter', 'firefighter_bonus'],
            $files['backgrounds'],
        );
    }

    private static function catalog(): Catalog
    {
        return Catalog::fromArrays(
            ['grunt' => ['faction' => 'russia', 'role' => 'rifleman']],
            [
                'ambush' => [
                    'fight' => ['always' => ['fight' => 'grunt']],
                    'hide' => ['usually' => [], 'sometimes' => ['fight' => 'grunt']],
                ],
                'quiet' => ['move-on' => ['always' => ['gain_health' => 'small']]],
            ],
            [
                'dutch-weapons' => [
                    'farm-shotgun' => ['slot' => 'weapon', 'tier' => 1],
                    'deer-rifle' => ['slot' => 'weapon', 'tier' => 2],
                ],
                'kit-radio' => ['walkie-talkie' => ['slot' => 'kit', 'kit' => 'radio', 'grade' => 1]],
                'drops-russia' => ['makarov-pm' => ['slot' => 'weapon', 'tier' => 1, 'faction' => 'russia']],
            ],
        );
    }

    /**
     * A content folder with a valid manifest, the five type folders and the given files.
     *
     * @param array<string, string> $files
     */
    private function content(array $files): string
    {
        $dir = $this->makeTempDirectory();
        $files += ['content.json' => '{"format": 3}'];
        foreach (ContentLoader::TYPES as $type) {
            mkdir($dir . '/' . $type);
        }
        foreach ($files as $name => $json) {
            self::writeFile($dir . '/' . $name, $json);
        }

        return $dir;
    }

    /**
     * An event file. Each choice has the given "text" lines, or none.
     *
     * @param array<string, list<string>> $choices
     */
    private static function event(string $id, array $choices, string $text = 'P'): string
    {
        $list = [];
        foreach ($choices as $choiceId => $lines) {
            $list[] = ['id' => $choiceId, 'label' => 'Choice'] + ($lines === [] ? [] : ['text' => $lines]);
        }

        return (string) json_encode(['id' => $id, 'title' => 'T', 'text' => [$text], 'choices' => $list]);
    }
}
