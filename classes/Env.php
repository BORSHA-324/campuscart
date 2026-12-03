<?php

declare(strict_types=1);

/**
 * Reads settings from the project's .env file.
 *
 * Values are kept inside this class only (not copied into $_ENV or getenv()),
 * so secrets such as the Gemini API key cannot leak through phpinfo() or
 * through code that dumps environment variables.
 */
class Env
{
    /** @var array<string, string> */
    private static array $values = [];
    private static bool $loaded = false;

    public static function load(string $file): void
    {
        self::$values = self::parse($file);
        self::$loaded = true;
    }

    /**
     * Reads KEY=VALUE lines from a file and returns them as an array.
     * Lines starting with # are comments; values may be wrapped in quotes.
     *
     * @return array<string, string>
     */
    public static function parse(string $file): array
    {
        if (!is_file($file) || !is_readable($file)) {
            throw new RuntimeException(
                'Configuration file .env not found. Copy .env.example to .env and edit it.'
            );
        }

        $values = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);

            // Skip comments and lines that are not KEY=VALUE
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key   = trim($key);
            $value = trim($value);

            // Allow optional quotes: KEY="value with spaces"
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
                $value = substr($value, 1, -1);
            }

            if ($key !== '') {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    /**
     * A real environment variable (e.g. set by Docker or CI) wins over .env,
     * so the same code runs on XAMPP and in containers.
     */
    public static function get(string $key, string $default = ''): string
    {
        $fromEnvironment = getenv($key);
        if ($fromEnvironment !== false) {
            return $fromEnvironment;
        }
        return self::$values[$key] ?? $default;
    }

    public static function getInt(string $key, int $default = 0): int
    {
        $value = self::get($key);
        return is_numeric($value) ? (int) $value : $default;
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $value = strtolower(self::get($key));
        if ($value === '') {
            return $default;
        }
        return in_array($value, ['1', 'true', 'yes', 'on'], true);
    }

    public static function isLoaded(): bool
    {
        return self::$loaded;
    }
}
