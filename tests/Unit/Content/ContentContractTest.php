<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Content;

use FreeCountry\Content\ContentContract;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Game\Catalog;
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
        self::assertSame([], $fills['aid-station']['hurt']);
    }

    public function testTheGameReadsTheEnemiesDialogueToo(): void
    {
        $files = ContentContract::dialogue(self::catalog());

        self::assertSame(ContentContract::ENEMY_LINES, $files['grunt']);
        self::assertSame(['loudspeaker'], $files['starikov']);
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
        );
    }

    /**
     * A content folder with a valid manifest, the four type folders and the given files.
     *
     * @param array<string, string> $files
     */
    private function content(array $files): string
    {
        $dir = $this->makeTempDirectory();
        $files += ['content.json' => '{"format": 2}'];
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
