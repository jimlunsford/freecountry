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
        self::assertCount(2, $content->event('sample-event')['choices']);
        self::assertContains('placeholderterm', $content->filter('slurs')['contains']);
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
        $dir = $this->content(['content.json' => '{"format": 2}']);

        self::assertStringContainsString('"format" must be 1', implode(' ', (new ContentLoader($dir))->validate()));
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
     * A content folder with a valid manifest, the four type folders and the given files.
     *
     * @param array<string, string> $files
     */
    private function content(array $files): string
    {
        $dir = $this->makeTempDirectory();
        $files += ['content.json' => '{"format": 1}'];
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
