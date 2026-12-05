<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Content;

use FreeCountry\Content\ContentException;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Tests\Support\TempDirectory;
use PHPUnit\Framework\TestCase;

final class ContentLoaderTest extends TestCase
{
    use TempDirectory;

    private const SAMPLE = __DIR__ . '/../../../content-sample';

    public function testTheSampleContentFollowsTheFormat(): void
    {
        self::assertSame([], (new ContentLoader(self::SAMPLE))->validate());
    }

    public function testLoadsAStory(): void
    {
        $story = (new ContentLoader(self::SAMPLE))->story('intro');

        self::assertSame('intro', $story['id']);
        self::assertNotSame('', $story['title']);
        self::assertNotSame([], $story['paragraphs']);
    }

    public function testLoadsDialogueEventsAndFilters(): void
    {
        $content = new ContentLoader(self::SAMPLE);

        self::assertArrayHasKey('greeting', $content->dialogue('sample-contact')['lines']);
        self::assertCount(2, $content->event('checkpoint')['choices']);
        self::assertContains('placeholderterm', $content->filter('slurs')['contains']);
    }

    public function testAnEnemyHasANameForUseInsideALine(): void
    {
        $content = new ContentLoader(self::SAMPLE);

        self::assertSame('the sample enemy (halcon)', $content->dialogue('halcon')['name_in_line']);
        self::assertNull($content->dialogue('harlan')['name_in_line']);
    }

    public function testANameForUseInsideALineCannotBeEmpty(): void
    {
        $dir = $this->content(['dialogue/blank.json' => '{"id": "blank", "speaker": "S", "name_in_line": " ", "lines": {"a": ["L"]}}']);

        self::assertContains(
            'dialogue/blank.json: "name_in_line" must be text and not empty.',
            (new ContentLoader($dir))->validate(),
        );
    }

    public function testReadsOneListOfDialogueLines(): void
    {
        $content = new ContentLoader(self::SAMPLE);

        self::assertSame(['Placeholder farewell line.'], $content->dialogueLines('sample-contact', 'farewell'));
    }

    public function testAMissingListOfDialogueLinesIsAnError(): void
    {
        $this->expectException(ContentException::class);
        $this->expectExceptionMessage('dialogue/sample-contact.json: no "battle_cry" lines.');

        (new ContentLoader(self::SAMPLE))->dialogueLines('sample-contact', 'battle_cry');
    }

    public function testAChoiceCanEndTwoWaysOrWithNoLine(): void
    {
        $dir = $this->content(['events/fork.json' => (string) json_encode([
            'id' => 'fork',
            'title' => 'T',
            'text' => ['P'],
            'choices' => [
                ['id' => 'both', 'label' => 'A', 'text' => ['Usually'], 'sometimes' => ['Sometimes']],
                ['id' => 'numbers-only', 'label' => 'B'],
                ['id' => 'sometimes-only', 'label' => 'C', 'sometimes' => ['Sometimes']],
            ],
        ])]);
        $content = new ContentLoader($dir);

        self::assertSame([], $content->validate());
        self::assertSame(
            [
                ['id' => 'both', 'label' => 'A', 'text' => ['Usually'], 'sometimes' => ['Sometimes']],
                ['id' => 'numbers-only', 'label' => 'B', 'text' => [], 'sometimes' => []],
                ['id' => 'sometimes-only', 'label' => 'C', 'text' => [], 'sometimes' => ['Sometimes']],
            ],
            $content->event('fork')['choices'],
        );
    }

    public function testAChoiceLineListCannotBeEmpty(): void
    {
        $dir = $this->content(['events/empty.json' => (string) json_encode([
            'id' => 'empty',
            'title' => 'T',
            'text' => ['P'],
            'choices' => [
                ['id' => 'one', 'label' => 'A', 'text' => []],
                ['id' => 'two', 'label' => 'B', 'sometimes' => 'not a list'],
                ['id' => 'three', 'label' => 'C', 'usually' => ['wrong name']],
            ],
        ])]);

        $problems = implode("\n", (new ContentLoader($dir))->validate());

        self::assertStringContainsString('events/empty.json choice 1: "text" must be a list of text lines.', $problems);
        self::assertStringContainsString('events/empty.json choice 2: "sometimes" must be a list of text lines.', $problems);
        self::assertStringContainsString('events/empty.json choice 3: unknown field "usually".', $problems);
    }

    public function testListsTheIdsOfAType(): void
    {
        self::assertSame(['intercept', 'intro'], (new ContentLoader(self::SAMPLE))->ids('story'));
    }

    public function testRefusesIdsThatCouldLeaveTheFolder(): void
    {
        $this->expectException(ContentException::class);

        (new ContentLoader(self::SAMPLE))->story('../../config/balance');
    }

    public function testRefusesUnknownTypes(): void
    {
        $this->expectException(\Throwable::class);

        (new ContentLoader(self::SAMPLE))->get('secrets', 'intro');
    }

    public function testAMissingFileIsAnError(): void
    {
        $this->expectException(ContentException::class);
        $this->expectExceptionMessage('story/nope.json: file not found');

        (new ContentLoader(self::SAMPLE))->story('nope');
    }

    public function testTheManifestMustNameThisFormat(): void
    {
        $dir = $this->content(['content.json' => '{"format": 1}']);

        self::assertStringContainsString('"format" must be 3', implode(' ', (new ContentLoader($dir))->validate()));
    }

    public function testReportsEveryKindOfMistake(): void
    {
        $dir = $this->content([
            'story/wrong-id.json' => '{"id": "other", "title": "T", "paragraphs": ["P"]}',
            'story/extra-field.json' => '{"id": "extra-field", "title": "T", "paragraphs": ["P"], "mood": "grim"}',
            'story/empty-title.json' => '{"id": "empty-title", "title": " ", "paragraphs": ["P"]}',
            'story/Bad_Name.json' => '{}',
            'story/broken.json' => '{"id": "broken",',
            'story/list.json' => '["not", "an", "object"]',
            'story/notes.txt' => 'stray file',
            'dialogue/flat.json' => '{"id": "flat", "speaker": "S", "lines": ["a"]}',
            'events/too-many.json' => self::event('too-many', 5),
            'events/twins.json' => '{"id": "twins", "title": "T", "text": ["P"], "choices": ['
                . '{"id": "same", "label": "A", "text": ["R"]}, {"id": "same", "label": "B", "text": ["R"]}]}',
            'filters/words.json' => '{"id": "words", "contains": "not a list", "whole_word": []}',
        ]);

        $problems = implode("\n", (new ContentLoader($dir))->validate());

        foreach ([
            'story/wrong-id.json: "id" must be "wrong-id"',
            'story/extra-field.json: unknown field "mood"',
            'story/empty-title.json: "title" must be text and not empty',
            'story/Bad_Name.json: file names use lowercase letters',
            'story/broken.json: not valid JSON',
            'story/list.json: must hold one JSON object',
            'story/notes.txt: only .json files belong here',
            'dialogue/flat.json: "lines" must be an object',
            'events/too-many.json: "choices" must be a list of 1 to 4 choices',
            'the id "same" is used twice',
            'filters/words.json',
        ] as $expected) {
            self::assertStringContainsString($expected, $problems);
        }
    }

    public function testLoadsGearWithEachItemsCard(): void
    {
        $content = new ContentLoader(self::SAMPLE);

        $dutch = $content->gear('dutch-weapons');
        self::assertSame('farm-shotgun', $dutch['items'][0]['id']);
        self::assertSame('Sample gear (farm-shotgun)', $dutch['items'][0]['name']);
        self::assertSame('Placeholder card line.', $dutch['items'][0]['card']);

        $drops = $content->gear('drops-russia');
        self::assertCount(10, $drops['items']);
        foreach ($drops['items'] as $item) {
            self::assertSame('Placeholder drop card line.', $item['card'], 'An item with no card of its own shows the file\'s.');
        }
    }

    public function testAnItemCardOverridesTheFilesCard(): void
    {
        $dir = $this->content(['gear/mixed.json' => (string) json_encode([
            'id' => 'mixed',
            'card' => 'For every item.',
            'items' => [['id' => 'plain', 'name' => 'Plain'], ['id' => 'special', 'name' => 'Special', 'card' => 'Its own.']],
        ])]);
        $content = new ContentLoader($dir);

        self::assertSame([], $content->validate());
        self::assertSame(['For every item.', 'Its own.'], array_column($content->gear('mixed')['items'], 'card'));
    }

    public function testReportsEveryKindOfGearMistake(): void
    {
        $dir = $this->content([
            'gear/no-cards.json' => '{"id": "no-cards", "items": [{"id": "rifle", "name": "Rifle"}]}',
            'gear/no-items.json' => '{"id": "no-items", "card": "C", "items": []}',
            'gear/bad-items.json' => (string) json_encode([
                'id' => 'bad-items',
                'card' => 'C',
                'items' => [
                    ['id' => 'Rifle', 'name' => 'R'],
                    ['id' => 'vest', 'name' => ' '],
                    ['id' => 'vest', 'name' => 'V', 'tier' => 2],
                    'helmet',
                    ['id' => 'pistol', 'name' => 'pistol'],
                    ['id' => 'old-vest', 'name' => 'élan vest'],
                    ['id' => 'sample-vest', 'name' => '9 Sample vest'],
                    ['id' => 'sample-pistol', 'name' => '.22 Sample pistol'],
                ],
            ]),
            'gear/blank-card.json' => '{"id": "blank-card", "card": "", "items": [{"id": "coat", "name": "Coat"}]}',
        ]);

        $problems = (new ContentLoader($dir))->validate();

        foreach ([
            'gear/no-cards.json item 1: no "card". Give the item one, or give the file a "card" for every item.',
            'gear/no-items.json: "items" must be a list of items.',
            'gear/bad-items.json item 1: "id" must be lowercase words joined by hyphens.',
            'gear/bad-items.json item 2: "name" must be text and not empty.',
            'gear/bad-items.json item 3: the id "vest" is used twice.',
            'gear/bad-items.json item 3: unknown field "tier".',
            'gear/bad-items.json item 4: must be an object.',
            'gear/bad-items.json item 5: "name" starts with a small letter. Every gear name starts with a capital.',
            'gear/bad-items.json item 6: "name" starts with a small letter. Every gear name starts with a capital.',
            'gear/blank-card.json: "card" must be text and not empty.',
        ] as $expected) {
            self::assertContains($expected, $problems);
        }
        foreach ($problems as $problem) {
            self::assertStringNotContainsString('item 7:', $problem, 'A name may start with a number.');
            self::assertStringNotContainsString('item 8:', $problem, 'Or with a caliber\'s dot.');
        }
    }

    public function testAFolderWithoutGearIsRefused(): void
    {
        $dir = $this->content([]);
        rmdir($dir . '/gear');

        self::assertSame(['Missing folder gear/.'], (new ContentLoader($dir))->validate());
    }

    public function testFourChoicesIsTheLimit(): void
    {
        $dir = $this->content(['events/four.json' => self::event('four', 4)]);

        self::assertSame([], (new ContentLoader($dir))->validate());
    }

    public function testEmptyFilterListsAreFine(): void
    {
        $dir = $this->content(['filters/slurs.json' => '{"id": "slurs", "contains": [], "whole_word": []}']);

        self::assertSame([], (new ContentLoader($dir))->validate());
        self::assertSame([], (new ContentLoader($dir))->filter('slurs')['contains']);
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

    private static function event(string $id, int $choices): string
    {
        $list = [];
        for ($i = 1; $i <= $choices; $i++) {
            $list[] = ['id' => 'choice-' . $i, 'label' => 'Choice ' . $i, 'text' => ['Result ' . $i]];
        }

        return (string) json_encode(['id' => $id, 'title' => 'T', 'text' => ['P'], 'choices' => $list]);
    }
}
