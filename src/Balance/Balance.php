<?php

declare(strict_types=1);

namespace FreeCountry\Balance;

use FreeCountry\Support\Settings;
use FreeCountry\Support\SettingsException;

/**
 * Every game number: patrols per day, health, damage, prices, XP, the daily reset.
 *
 * The numbers live in config/balance.php. Code reads them by name, such as
 * $balance->int('patrol.per_day'), and never hard-codes a game number.
 */
final class Balance extends Settings
{
    /**
     * @param array<array-key, mixed> $data
     */
    public function __construct(array $data)
    {
        parent::__construct($data, 'balance');
    }

    public static function load(string $path): self
    {
        if (!is_file($path)) {
            throw new SettingsException(sprintf('Balance file not found: %s', $path));
        }

        $data = (static fn (string $file): mixed => require $file)($path);
        if (!is_array($data)) {
            throw new SettingsException('The balance file must return an array.');
        }

        return new self($data);
    }
}
