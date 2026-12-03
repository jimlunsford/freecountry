<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Support;

use FreeCountry\Support\Logger;
use FreeCountry\Tests\Support\TempDirectory;
use PHPUnit\Framework\TestCase;

final class LoggerTest extends TestCase
{
    use TempDirectory;

    public function testWritesOneLineWithLevelTimeAndContext(): void
    {
        $path = $this->makeTempDirectory() . '/logs/freecountry.log';

        (new Logger($path))->warning('Missing art.', ['name' => 'scene-nowhere']);

        self::assertMatchesRegularExpression(
            '#\A\[\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\] WARNING Missing art\. \{"name":"scene-nowhere"\}\n\z#',
            (string) file_get_contents($path),
        );
    }

    public function testCreatesTheFolderWithoutWorldAccess(): void
    {
        $dir = $this->makeTempDirectory() . '/logs';

        (new Logger($dir . '/freecountry.log'))->info('Started.');

        self::assertDirectoryExists($dir);
        self::assertSame(0, fileperms($dir) & 0007, 'Other users get no access to the log folder.');
    }

    public function testAMessageCannotForgeExtraLogLines(): void
    {
        $path = $this->makeTempDirectory() . '/freecountry.log';

        (new Logger($path))->error("Bad input\n[2026-01-01T00:00:00Z] INFO Fake line");

        self::assertSame(1, substr_count((string) file_get_contents($path), "\n"));
    }

    public function testDetailIsIndentedUnderTheLine(): void
    {
        $path = $this->makeTempDirectory() . '/freecountry.log';

        (new Logger($path))->error('Broke.', [], "#0 first\n#1 second");

        self::assertStringEndsWith("Broke.\n    #0 first\n    #1 second\n", (string) file_get_contents($path));
    }

    public function testAppendsInsteadOfOverwriting(): void
    {
        $path = $this->makeTempDirectory() . '/freecountry.log';
        $logger = new Logger($path);

        $logger->info('One.');
        $logger->info('Two.');

        self::assertSame(2, substr_count((string) file_get_contents($path), "\n"));
    }
}
