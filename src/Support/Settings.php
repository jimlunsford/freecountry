<?php

declare(strict_types=1);

namespace FreeCountry\Support;

/**
 * Read-only, typed access to a nested settings array using dot paths.
 *
 * Config and Balance both build on this. A key like "db.host" reads $data['db']['host'].
 * Every getter checks the type, so a wrong value fails loudly at the point of use.
 */
abstract class Settings
{
    /**
     * @param array<array-key, mixed> $data
     * @param string $label Shown in error messages, for example "config" or "balance".
     */
    public function __construct(
        private readonly array $data,
        private readonly string $label,
    ) {
    }

    final public function has(string $key): bool
    {
        try {
            $this->get($key);
        } catch (SettingsException) {
            return false;
        }

        return true;
    }

    final public function get(string $key): mixed
    {
        $value = $this->data;

        foreach (explode('.', $key) as $part) {
            if (!is_array($value) || !array_key_exists($part, $value)) {
                throw new SettingsException(sprintf('Missing %s setting "%s".', $this->label, $key));
            }
            $value = $value[$part];
        }

        return $value;
    }

    final public function string(string $key): string
    {
        $value = $this->get($key);
        if (!is_string($value)) {
            throw $this->wrongType($key, 'a string', $value);
        }

        return $value;
    }

    final public function int(string $key): int
    {
        $value = $this->get($key);
        if (!is_int($value)) {
            throw $this->wrongType($key, 'a whole number', $value);
        }

        return $value;
    }

    final public function float(string $key): float
    {
        $value = $this->get($key);
        if (!is_float($value) && !is_int($value)) {
            throw $this->wrongType($key, 'a number', $value);
        }

        return (float) $value;
    }

    final public function bool(string $key): bool
    {
        $value = $this->get($key);
        if (!is_bool($value)) {
            throw $this->wrongType($key, 'true or false', $value);
        }

        return $value;
    }

    /**
     * @return array<array-key, mixed>
     */
    final public function array(string $key): array
    {
        $value = $this->get($key);
        if (!is_array($value)) {
            throw $this->wrongType($key, 'a list or group', $value);
        }

        return $value;
    }

    /**
     * All settings as one flat array of dot paths, for example ['db.host' => '127.0.0.1'].
     *
     * Lists (arrays with keys 0, 1, 2...) stay whole and count as a single value.
     *
     * @return array<string, mixed>
     */
    final public function flatten(): array
    {
        return self::flattenArray($this->data);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, mixed>
     */
    final public static function flattenArray(array $data, string $prefix = ''): array
    {
        $flat = [];
        foreach ($data as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if (is_array($value) && $value !== [] && !array_is_list($value)) {
                $flat += self::flattenArray($value, $path);
            } else {
                $flat[$path] = $value;
            }
        }

        return $flat;
    }

    private function wrongType(string $key, string $expected, mixed $actual): SettingsException
    {
        return new SettingsException(sprintf(
            'The %s setting "%s" must be %s, got %s.',
            $this->label,
            $key,
            $expected,
            get_debug_type($actual),
        ));
    }
}
