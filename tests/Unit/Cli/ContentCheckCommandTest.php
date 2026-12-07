<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Cli;

use FreeCountry\Cli\ContentCheckCommand;
use FreeCountry\Content\ContentLoader;
use FreeCountry\Support\Files;
use FreeCountry\Tests\Support\TempDirectory;
use PHPUnit\Framework\TestCase;

final class ContentCheckCommandTest extends TestCase
{
    use TempDirectory;

    private const ROOT = __DIR__ . '/../../..';

    public function testTheSampleContentPasses(): void
    {
        [$code, $out, $err] = $this->check([]);

        self::assertSame(0, $code, $err);
        self::assertMatchesRegularExpression('/OK\. \d+ files, no problems\./', $out);
    }

    public function testAFormatMistakeFails(): void
    {
        $dir = $this->copyOfTheSample();
        file_put_contents($dir . '/story/intro.json', '{"id": "intro"}');

        [$code, , $err] = $this->check([$dir]);

        self::assertSame(1, $code);
        self::assertStringContainsString('story/intro.json: "title" must be text and not empty.', $err);
    }

    public function testContentThatLacksWhatTheGameReadsFails(): void
    {
        $dir = $this->copyOfTheSample();
        unlink($dir . '/events/fever.json');
        unlink($dir . '/dialogue/harlan.json');

        [$code, , $err] = $this->check([$dir]);

        self::assertSame(1, $code);
        self::assertStringContainsString('2 problems:', $err);
        self::assertStringContainsString('dialogue/harlan.json is missing.', $err);
        self::assertStringContainsString('events/fever.json is missing.', $err);
    }

    public function testTheNetsLinesMustSayItsNumbers(): void
    {
        $dir = $this->copyOfTheSample();
        $file = $dir . '/dialogue/radio-net.json';
        $json = json_decode((string) file_get_contents($file), true);
        self::assertIsArray($json);
        self::assertIsArray($json['lines']);
        $json['lines']['too_fast'] = ['Placeholder radio net line (too_fast), 60.'];
        file_put_contents($file, json_encode($json));

        [$code, , $err] = $this->check([$dir]);

        self::assertSame(1, $code);
        self::assertStringContainsString('dialogue/radio-net.json "too_fast": config/balance.php has net.wait_seconds at 30, so the line needs 30.', $err);
    }

    public function testShowsHelp(): void
    {
        [$code, $out] = $this->check(['--help']);

        self::assertSame(0, $code);
        self::assertStringContainsString('Usage: bin/content-check', $out);
    }

    public function testTakesOneFolderAtMost(): void
    {
        [$code, , $err] = $this->check(['one', 'two']);

        self::assertSame(2, $code);
        self::assertStringContainsString('Give at most one folder.', $err);
    }

    /**
     * @param list<string> $args
     * @return array{int, string, string}
     */
    private function check(array $args): array
    {
        $out = fopen('php://memory', 'w+');
        $err = fopen('php://memory', 'w+');
        self::assertIsResource($out);
        self::assertIsResource($err);

        $code = (new ContentCheckCommand((string) realpath(self::ROOT), $out, $err))->run($args);

        rewind($out);
        rewind($err);

        return [$code, (string) stream_get_contents($out), (string) stream_get_contents($err)];
    }

    private function copyOfTheSample(): string
    {
        $dir = $this->makeTempDirectory();
        $source = (string) realpath(self::ROOT . '/content-sample');
        self::writeFile($dir . '/' . ContentLoader::MANIFEST, (string) file_get_contents($source . '/' . ContentLoader::MANIFEST));
        foreach (ContentLoader::TYPES as $type) {
            mkdir($dir . '/' . $type);
            foreach (Files::glob($source . '/' . $type . '/*.json') as $file) {
                copy($file, $dir . '/' . $type . '/' . basename($file));
            }
        }

        return $dir;
    }
}
