<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit;

use FreeCountry\Support\Files;
use PHPUnit\Framework\TestCase;

/**
 * House rules from CLAUDE.md that a test can check.
 */
final class SourceRulesTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** Folders that hold our own text files. vendor/ and the font files are not ours. */
    private const OWN_PATHS = [
        'bin', 'config', 'content-sample', 'deploy', 'docs', 'migrations', 'public', 'resources', 'src', 'templates', 'tests', '.github',
    ];

    /**
     * Email templates may use style attributes: email apps ignore stylesheets. They still may not
     * hold scripts or event handlers, and they load nothing from the web.
     */
    private const EMAIL_TEMPLATES = '/templates/email/';

    /** Our own files with no extension, outside bin/. */
    private const OWN_SCRIPTS = ['deploy/freecountry-deploy', 'deploy/freecountry-mail-setup'];

    public function testTemplatesOnlyPrintEscapedValuesOrTrustedHtml(): void
    {
        foreach (self::files(['templates'], ['php']) as $file) {
            preg_match_all('/<\?=\s*(.*?)\s*\?>/s', self::read($file), $matches);

            foreach ($matches[1] as $expression) {
                self::assertMatchesRegularExpression(
                    '/\A(?:e\(|\$view->|\$[A-Za-z]+Html\z)/',
                    $expression,
                    sprintf('%s prints "%s" raw. Use e(), a $view helper, or a variable ending in Html.', $file, $expression),
                );
            }
        }
    }

    public function testTemplatesHaveNoInlineScriptsOrStyles(): void
    {
        foreach (self::files(['templates'], ['php']) as $file) {
            $html = self::read($file);

            self::assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)/i', $html, $file . ' has an inline script.');
            self::assertDoesNotMatchRegularExpression('/<style\b/i', $html, $file . ' has a <style> block.');
            self::assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $html, $file . ' has an inline event handler.');

            if (str_contains($file, self::EMAIL_TEMPLATES)) {
                self::assertDoesNotMatchRegularExpression('/<(?:script|img|link|iframe)\b/i', $html, $file . ' loads something into an email.');
                continue;
            }
            self::assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $html, $file . ' has a style attribute.');
        }
    }

    public function testEveryPhpFileIsStrict(): void
    {
        $files = array_merge(self::files(['config', 'public', 'src', 'templates', 'tests'], ['php']), self::binScripts());

        foreach ($files as $file) {
            self::assertStringContainsString('declare(strict_types=1);', self::read($file), $file);
        }
    }

    public function testNoEmDashesOrEnDashes(): void
    {
        $files = array_merge(
            self::files(self::OWN_PATHS, ['php', 'md', 'json', 'css', 'js', 'sql', 'svg', 'yml', 'neon', 'dist', 'txt', 'html', 'conf']),
            self::binScripts(),
            array_map(static fn (string $script): string => self::ROOT . '/' . $script, self::OWN_SCRIPTS),
            [self::ROOT . '/README.md', self::ROOT . '/CLAUDE.md'],
        );

        foreach ($files as $file) {
            if (str_contains($file, '/assets/fonts/')) {
                continue;
            }

            $text = self::read($file);
            self::assertStringNotContainsString("\u{2014}", $text, $file . ' has an em dash. Use a period, comma or colon.');
            self::assertStringNotContainsString("\u{2013}", $text, $file . ' has an en dash. Use "to" or a hyphen.');
        }
    }

    public function testTheDeployFilesAreExecutableAndNameNoServer(): void
    {
        foreach (self::OWN_SCRIPTS as $script) {
            self::assertTrue(is_executable(self::ROOT . '/' . $script), $script . ' must be executable.');
        }

        // Public files call it "the server". Its own hostname and users stay on the server.
        $files = array_merge(
            self::files(['deploy'], ['conf', 'md']),
            array_map(static fn (string $script): string => self::ROOT . '/' . $script, self::OWN_SCRIPTS),
        );
        foreach ($files as $file) {
            self::assertDoesNotMatchRegularExpression('#\bvps\d*\.|/home/#i', self::read($file), $file . ' names something on the server.');
        }
    }

    public function testTheConfigExampleHoldsNoSecrets(): void
    {
        $example = self::read(self::ROOT . '/config/config.example.php');

        self::assertMatchesRegularExpression("/'password' => '',/", $example);
    }

    public function testGitIgnoresVendorConfigAndLogs(): void
    {
        $ignore = self::read(self::ROOT . '/.gitignore');

        foreach (['/vendor/', '/config/config.php', '*.log'] as $pattern) {
            self::assertStringContainsString($pattern, $ignore);
        }
    }

    /**
     * @param list<string> $directories Relative to the project root.
     * @param list<string> $extensions
     * @return list<string>
     */
    private static function files(array $directories, array $extensions): array
    {
        $files = [];
        foreach ($directories as $directory) {
            $path = self::ROOT . '/' . $directory;
            if (!is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ($file instanceof \SplFileInfo && $file->isFile() && in_array($file->getExtension(), $extensions, true)) {
                    $files[] = $file->getPathname();
                }
            }
        }

        sort($files);

        return $files;
    }

    /**
     * @return list<string>
     */
    private static function binScripts(): array
    {
        return array_values(array_filter(Files::glob(self::ROOT . '/bin/*'), is_file(...)));
    }

    private static function read(string $file): string
    {
        $text = file_get_contents($file);
        self::assertIsString($text, 'Could not read ' . $file);

        return $text;
    }
}
