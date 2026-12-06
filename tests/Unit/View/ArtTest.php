<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\View;

use FreeCountry\Account\Background;
use FreeCountry\Game\Catalog;
use FreeCountry\Support\Files;
use FreeCountry\Support\Logger;
use FreeCountry\Tests\Support\TempDirectory;
use FreeCountry\View\Art;
use FreeCountry\View\Assets;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ArtTest extends TestCase
{
    use TempDirectory;

    private const PUBLIC = __DIR__ . '/../../../public';

    private const CONFIG = __DIR__ . '/../../../config';

    public function testFindsArtByName(): void
    {
        self::assertSame('scene-town.svg', $this->art()->file('scene-town'));
    }

    public function testUrlsCarryAVersion(): void
    {
        self::assertMatchesRegularExpression('#\A/assets/art/scene-town\.svg\?v=\d+\z#', $this->art()->url('scene-town'));
    }

    public function testFinishedArtWinsOverAPlaceholder(): void
    {
        $public = $this->makeTempDirectory();
        self::writeFile($public . '/assets/art/scene-town.svg', '<svg/>');
        self::writeFile($public . '/assets/art/scene-town.webp', 'webp');
        self::writeFile($public . '/assets/art/missing.svg', '<svg/>');

        self::assertSame('scene-town.webp', (new Art(new Assets($public)))->file('scene-town'));
    }

    public function testUnknownArtShowsTheFallbackAndLogsIt(): void
    {
        $log = $this->makeTempDirectory() . '/art.log';

        $url = $this->art(new Logger($log))->url('scene-nowhere');

        self::assertStringStartsWith('/assets/art/missing.svg', $url);
        self::assertStringContainsString('Missing art', (string) file_get_contents($log));
        self::assertStringContainsString('scene-nowhere', (string) file_get_contents($log));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badNames(): iterable
    {
        yield 'a path' => ['../config/balance'];
        yield 'a file name' => ['scene-town.svg'];
        yield 'capitals' => ['Scene-Town'];
        yield 'underscore' => ['scene_town'];
        yield 'empty' => [''];
    }

    #[DataProvider('badNames')]
    public function testRefusesBadNames(string $name): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->art()->url($name);
    }

    public function testImgTagsEscapeTheirText(): void
    {
        $html = $this->art()->img('scene-town', 'A "quoted" <town>', 'feed__art');

        self::assertStringContainsString('alt="A &quot;quoted&quot; &lt;town&gt;"', $html);
        self::assertStringContainsString('class="feed__art"', $html);
    }

    public function testTheArtTheInterfaceNeedsIsThere(): void
    {
        $art = $this->art();

        foreach ([Art::FALLBACK, 'icon-app', 'icon-town', 'icon-patrol', 'icon-gear', 'icon-safehouse', 'icon-map'] as $name) {
            self::assertNotNull($art->file($name), sprintf('public/assets/art/ needs %s.', $name));
        }
    }

    public function testEveryEnemyHasItsPortraitAndEveryBackgroundItsPlayerPortrait(): void
    {
        $art = $this->art();

        $enemies = array_keys(Catalog::load(self::CONFIG)->enemies());
        self::assertCount(24, $enemies, 'All six sides, four enemies each.');
        foreach ($enemies as $id) {
            self::assertNotNull($art->file('enemy-' . $id), sprintf('public/assets/art/ needs enemy-%s.', $id));
        }
        foreach (Background::cases() as $background) {
            self::assertNotNull($art->file('portrait-player-' . $background->value), sprintf('public/assets/art/ needs portrait-player-%s.', $background->value));
        }
    }

    public function testEveryBossHasItsPortraitEveryBossGearItsArtAndTheTownItsThreeLooks(): void
    {
        $art = $this->art();
        $story = Catalog::load(self::CONFIG)->story();

        self::assertCount(2, $story->runs, 'Two boss runs.');
        foreach ($story->runs as $run) {
            self::assertNotNull($art->file('enemy-' . $run->boss), sprintf('public/assets/art/ needs enemy-%s.', $run->boss));
        }
        self::assertCount(2, $story->bossGear, 'A piece for each boss.');
        foreach (array_keys($story->bossGear) as $id) {
            self::assertNotNull($art->file('item-' . $id), sprintf('public/assets/art/ needs item-%s.', $id));
        }
        foreach (['scene-town', 'scene-town-after-bakalar', 'scene-town-freed'] as $name) {
            self::assertNotNull($art->file($name), sprintf('public/assets/art/ needs %s.', $name));
        }
    }

    public function testEveryFileInTheArtFolderCanBeLoadedByName(): void
    {
        $files = Files::glob(self::PUBLIC . '/assets/art/*');
        $pattern = '/\A[a-z0-9]+(?:-[a-z0-9]+)*\.(?:' . implode('|', Art::FORMATS) . ')\z/';

        self::assertNotSame([], $files);
        foreach ($files as $file) {
            self::assertMatchesRegularExpression($pattern, basename($file));
        }
    }

    private function art(?Logger $logger = null): Art
    {
        return new Art(new Assets((string) realpath(self::PUBLIC)), $logger);
    }
}
