<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Deploy;

use FreeCountry\Config\ConfigLoader;
use PHPUnit\Framework\TestCase;

/**
 * deploy/freecountry-mail-setup checks the config it writes against its own copy of the keys,
 * because it can run before the release that reads them is deployed. That copy must match
 * ConfigLoader::KEYS.
 */
final class MailSetupScriptTest extends TestCase
{
    private const SCRIPT = __DIR__ . '/../../../deploy/freecountry-mail-setup';

    public function testTheScriptChecksEveryKeyTheGameRequires(): void
    {
        $script = (string) file_get_contents(self::SCRIPT);
        self::assertSame(1, preg_match('/^\$keys = \[\n(.*?)\n\];$/ms', $script, $match), 'The script has no $keys list.');
        self::assertSame(
            count(ConfigLoader::KEYS),
            preg_match_all("/^    '([a-z_.]+)' => '([a-z]+)',$/m", $match[1], $lines, PREG_SET_ORDER),
            'Every line of the list is a key and a type.',
        );

        $keys = [];
        foreach ($lines as $line) {
            $keys[$line[1]] = $line[2];
        }

        self::assertSame(ConfigLoader::KEYS, $keys);
    }

    public function testTheKeyNeverReachesACommandLineOrTheScreen(): void
    {
        $script = (string) file_get_contents(self::SCRIPT);

        // Read hidden, sent to PHP on standard input with the printf builtin, then forgotten.
        self::assertStringContainsString('read -r -s -p "Brevo SMTP key', $script);
        self::assertStringContainsString("printf '%s\\n%s\\n' \"\$SMTP_LOGIN\" \"\$SMTP_KEY\" |", $script);
        self::assertSame(2, substr_count($script, '"$SMTP_KEY"'), 'The key is used only in its check and on standard input.');
        self::assertStringNotContainsString('set -x', $script);
        self::assertStringNotContainsString('export SMTP_KEY', $script);
    }
}
